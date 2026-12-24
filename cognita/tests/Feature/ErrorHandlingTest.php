<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Tests cover error responses shown to signed-in users. */
class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);

        Route::middleware('auth')->get('/__test/boom', static function (): void {
            throw new RuntimeException('database password hunter2 at /srv/app/secret.php line 42');
        });
    }

    public function test_a_server_error_shows_a_generic_message_without_system_details(): void
    {
        $student = User::factory()->student()->create();

        $response = $this->actingAs($student)->getJson('/__test/boom');

        $response->assertStatus(500)
            ->assertJsonPath('message', 'Something went wrong on our side. Please try again in a moment. If the problem keeps happening, contact support.');

        $this->assertStringNotContainsString('hunter2', $response->getContent());
        $this->assertStringNotContainsString('secret.php', $response->getContent());
    }

    public function test_a_missing_page_still_returns_404(): void
    {
        $student = User::factory()->student()->create();

        $this->actingAs($student)->getJson('/__test/missing-page')->assertNotFound();
    }

    public function test_guests_are_redirected_to_sign_in_when_debug_is_disabled(): void
    {
        config(['app.debug' => false]);

        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_an_inertia_server_error_returns_a_valid_inertia_error_page(): void
    {
        config(['app.debug' => false]);

        $student = User::factory()->student()->create();
        $version = app(HandleInertiaRequests::class)->version(Request::create('/'));

        $response = $this->actingAs($student)->withHeaders(array_filter([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
        ], static fn (?string $value): bool => $value !== null))->get('/__test/boom');

        $response->assertStatus(500)
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Error')
            ->assertJsonPath('props.status', 500)
            ->assertJsonPath('props.title', 'Something went wrong');
    }
}
