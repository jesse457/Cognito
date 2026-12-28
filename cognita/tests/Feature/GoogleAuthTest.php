<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Tests cover Google OAuth sign-in, account linking, and failure handling. */
class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
    }

    /** Fakes the Google token and profile endpoints for one sign-in. */
    private function fakeGoogle(array $profile = []): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
                'token_type' => 'Bearer',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(array_merge([
                'sub' => 'google-123',
                'email' => 'ada@example.com',
                'email_verified' => true,
                'name' => 'Ada Lovelace',
            ], $profile)),
        ]);
    }

    /** Starts the OAuth flow and returns the generated state value. */
    private function beginGoogleSignIn(): string
    {
        $response = $this->get('/auth/google/redirect');
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('google-client-id', $query['client_id'] ?? null);
        $this->assertSame('http://localhost/auth/google/callback', $query['redirect_uri'] ?? null);
        $this->assertSame('openid email profile', $query['scope'] ?? null);
        $this->assertNotEmpty($query['state'] ?? null);

        return (string) $query['state'];
    }

    /** Completes the OAuth callback with the given state and authorization code. */
    private function completeGoogleSignIn(string $state, string $code = 'auth-code', array $extra = []): TestResponse
    {
        return $this->get('/auth/google/callback?'.http_build_query(array_merge([
            'state' => $state,
            'code' => $code,
        ], $extra)));
    }

    public function test_google_sign_in_creates_a_student_account_and_signs_in(): void
    {
        $this->fakeGoogle();

        $state = $this->beginGoogleSignIn();
        $response = $this->completeGoogleSignIn($state);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'ada@example.com')->firstOrFail();

        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertSame('google-123', $user->google_id);
        $this->assertSame(UserRole::Student, $user->role);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotSame('', $user->password);
        $this->assertNotSame('password', $user->password);

        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== 'https://oauth2.googleapis.com/token') {
                return false;
            }

            return $request->method() === 'POST'
                && $request['code'] === 'auth-code'
                && $request['client_id'] === 'google-client-id'
                && $request['client_secret'] === 'google-client-secret'
                && $request['redirect_uri'] === 'http://localhost/auth/google/callback'
                && $request['grant_type'] === 'authorization_code';
        });

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://openidconnect.googleapis.com/v1/userinfo'
            && $request->hasHeader('Authorization', 'Bearer google-access-token'));
    }

    public function test_google_sign_in_links_an_existing_email_account(): void
    {
        $this->fakeGoogle();

        $user = User::factory()->student()->create([
            'name' => 'Ada Existing',
            'email' => 'ada@example.com',
            'google_id' => null,
        ]);

        $state = $this->beginGoogleSignIn();
        $this->completeGoogleSignIn($state)->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $user->refresh();

        $this->assertSame('google-123', $user->google_id);
        $this->assertSame('Ada Existing', $user->name);
        $this->assertSame(1, User::query()->where('email', 'ada@example.com')->count());
    }

    public function test_google_sign_in_rejects_an_email_linked_to_another_google_account(): void
    {
        $this->fakeGoogle();

        $user = User::factory()->student()->create([
            'email' => 'ada@example.com',
            'google_id' => 'another-google-account',
        ]);

        $state = $this->beginGoogleSignIn();
        $response = $this->completeGoogleSignIn($state);

        $response->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $user->refresh();
        $this->assertSame('another-google-account', $user->google_id);
    }

    public function test_google_sign_in_rejects_an_unverified_email(): void
    {
        $this->fakeGoogle(['email_verified' => false]);

        $state = $this->beginGoogleSignIn();
        $response = $this->completeGoogleSignIn($state);

        $response->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'ada@example.com']);
    }

    public function test_google_sign_in_rejects_a_suspended_account(): void
    {
        $this->fakeGoogle();

        $user = User::factory()->student()->create([
            'email' => 'ada@example.com',
            'status' => UserStatus::Suspended,
            'google_id' => null,
        ]);

        $state = $this->beginGoogleSignIn();
        $response = $this->completeGoogleSignIn($state);

        $response->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $user->refresh();
        $this->assertNull($user->google_id);
    }

    public function test_google_sign_in_rejects_an_invalid_state(): void
    {
        Http::fake();

        $this->beginGoogleSignIn();
        $response = $this->completeGoogleSignIn('wrong-state');

        $response->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_google_sign_in_rejects_a_cancelled_consent_screen(): void
    {
        Http::fake();

        $state = $this->beginGoogleSignIn();
        $response = $this->completeGoogleSignIn($state, '', ['error' => 'access_denied']);

        $response->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_google_sign_in_handles_a_failed_token_exchange(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        $state = $this->beginGoogleSignIn();
        $response = $this->completeGoogleSignIn($state);

        $response->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'ada@example.com']);
    }

    public function test_the_google_button_is_enabled_only_when_configured(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/SignIn')
                ->where('googleEnabled', true)
            );

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Register')
                ->where('googleEnabled', true)
            );

        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/SignIn')
                ->where('googleEnabled', false)
            );

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Register')
                ->where('googleEnabled', false)
            );
    }

    public function test_google_sign_in_redirects_back_when_not_configured(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        Http::fake();

        $this->get('/auth/google/redirect')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        Http::assertNothingSent();
    }
}
