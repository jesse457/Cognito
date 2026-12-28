<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signs users in with Google OAuth and links Google accounts to Cognita users.
 *
 * The flow uses an OAuth state value stored in the session, exchanges the
 * authorization code for an access token, and reads the verified Google
 * profile. New accounts are Students; existing accounts keep their role.
 */
class GoogleAuthController extends Controller
{
    private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    /**
     * Redirects the browser to Google's consent screen with a one-time state.
     *
     * Writes the OAuth state to the session.
     *
     * @param  Request  $request  Current request.
     * @return RedirectResponse Redirects to Google, or back to sign-in when Google is not configured.
     */
    public function redirectToGoogle(Request $request): RedirectResponse
    {
        if (! $this->configured()) {
            return $this->fail('Google sign-in is not available right now. Please sign in with your email and password.');
        }

        $state = Str::random(64);
        $request->session()->put('auth.google.state', $state);

        $query = http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away(self::AUTHORIZE_URL.'?'.$query);
    }

    /**
     * Handles the Google OAuth callback, links or creates the user, and signs in.
     *
     * Validates the session state before exchanging the code. Writes the user
     * record when the Google account is new or not linked yet, then regenerates
     * the session ID.
     *
     * @param  Request  $request  Current request with Google's `state` and `code` query values.
     * @return RedirectResponse Redirects to the intended page or dashboard, or back to sign-in with an error flash message.
     */
    public function callback(Request $request): RedirectResponse
    {
        $expectedState = $request->session()->pull('auth.google.state');
        $state = $request->query('state');

        if (! is_string($expectedState) || $expectedState === '' || ! is_string($state) || ! hash_equals($expectedState, $state)) {
            return $this->fail('Your Google sign-in session expired. Please try again.');
        }

        if ($request->filled('error')) {
            return $this->fail('Google sign-in was cancelled. Please try again.');
        }

        $code = $request->query('code');

        if (! is_string($code) || $code === '') {
            return $this->fail('Google sign-in did not return an authorization code. Please try again.');
        }

        if (! $this->configured()) {
            return $this->fail('Google sign-in is not available right now. Please sign in with your email and password.');
        }

        try {
            $tokenResponse = Http::asForm()
                ->acceptJson()
                ->timeout(10)
                ->post(self::TOKEN_URL, [
                    'code' => $code,
                    'client_id' => $this->clientId(),
                    'client_secret' => $this->clientSecret(),
                    'redirect_uri' => $this->redirectUri(),
                    'grant_type' => 'authorization_code',
                ]);

            if ($tokenResponse->failed()) {
                Log::warning('Google OAuth token exchange failed.', ['status' => $tokenResponse->status()]);

                return $this->fail('We could not complete Google sign-in. Please try again.');
            }

            $accessToken = $tokenResponse->json('access_token');

            if (! is_string($accessToken) || $accessToken === '') {
                Log::warning('Google OAuth token response did not include an access token.');

                return $this->fail('We could not complete Google sign-in. Please try again.');
            }

            $profileResponse = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(10)
                ->get(self::USERINFO_URL);

            if ($profileResponse->failed()) {
                Log::warning('Google OAuth profile request failed.', ['status' => $profileResponse->status()]);

                return $this->fail('We could not read your Google profile. Please try again.');
            }

            $profile = $profileResponse->json();
        } catch (Throwable $error) {
            report($error);

            return $this->fail('We could not reach Google to sign you in. Please try again.');
        }

        if (! is_array($profile)) {
            return $this->fail('We could not read your Google profile. Please try again.');
        }

        $googleId = $profile['sub'] ?? null;
        $email = $profile['email'] ?? null;
        $verified = filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOL);

        if (
            ! is_string($googleId)
            || $googleId === ''
            || ! is_string($email)
            || trim($email) === ''
            || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false
            || ! $verified
        ) {
            return $this->fail('Google did not share a verified email address. Please use another sign-in method.');
        }

        $email = mb_strtolower(trim($email));

        $user = User::query()->where('google_id', $googleId)->first();

        if ($user === null) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null && $user->google_id !== null && $user->google_id !== $googleId) {
                return $this->fail('This email address is linked to a different Google account. Please use that account or sign in with your password.');
            }
        }

        if ($user !== null && ! $user->isActive()) {
            return $this->fail('This account is suspended. Please contact your administrator.');
        }

        if ($user === null) {
            $name = $profile['name'] ?? null;
            $name = is_string($name) && trim($name) !== ''
                ? mb_substr(trim($name), 0, 80)
                : Str::before($email, '@');

            $user = new User([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(64),
                'role' => UserRole::Student,
                'status' => UserStatus::Active,
            ]);
            $user->forceFill([
                'google_id' => $googleId,
                'email_verified_at' => now(),
            ])->save();
        } elseif ($user->google_id === null) {
            $user->forceFill([
                'google_id' => $googleId,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /** Returns whether the Google OAuth client credentials are configured. */
    private function configured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    /** Returns the configured Google OAuth client ID. */
    private function clientId(): string
    {
        return trim((string) config('services.google.client_id'));
    }

    /** Returns the configured Google OAuth client secret. */
    private function clientSecret(): string
    {
        return trim((string) config('services.google.client_secret'));
    }

    /** Returns the configured callback URL, falling back to the application route. */
    private function redirectUri(): string
    {
        $configured = trim((string) config('services.google.redirect'));

        return $configured !== '' ? $configured : route('auth.google.callback');
    }

    /** Redirects to sign-in with a Google sign-in error flash message. */
    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->with('error', $message);
    }
}
