<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Handles sign-in, registration, and sign-out for all roles. Registration
 * always creates a student account. Instructor accounts are promoted by an
 * administrator.
 */
class AuthController extends Controller
{
    /**
     * Shows the sign-in page.
     *
     * No database records are written and no session data is changed.
     *
     * @return Response Inertia response rendering `Auth/SignIn` with a `googleEnabled` flag.
     */
    public function showLogin(): Response
    {
        return Inertia::render('Auth/SignIn', [
            'googleEnabled' => $this->googleEnabled(),
        ]);
    }

    /**
     * Signs in a user with the submitted email and password, then redirects to
     * the intended page or the dashboard.
     *
     * Writes rate limiter attempts in the cache and regenerates the session ID
     * on success. Throws a validation exception with an `email` message when
     * too many attempts were made or when the credentials do not match.
     *
     * @param  LoginRequest  $request  Validated email, password, and optional remember flag.
     * @return RedirectResponse Redirects to the intended URL or the dashboard route.
     */
    public function login(LoginRequest $request): RedirectResponse
    {
        /** @var array{email: string, password: string} $credentials */
        $credentials = $request->validated();

        $email = mb_strtolower($credentials['email']);
        $throttleKey = $email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many sign-in attempts. Please try again in a minute.',
            ]);
        }

        $remember = $request->boolean('remember');

        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password']], $remember)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'The email or password you entered is incorrect. Please check your details and try again.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Shows the registration page.
     *
     * No database records are written and no session data is changed.
     *
     * @return Response Inertia response rendering `Auth/Register` with a `googleEnabled` flag.
     */
    public function showRegister(): Response
    {
        return Inertia::render('Auth/Register', [
            'googleEnabled' => $this->googleEnabled(),
        ]);
    }

    /**
     * Creates a new student account, signs the user in, and redirects to the
     * dashboard.
     *
     * Creates the user record in the database and regenerates the session ID.
     *
     * @param  RegisterRequest  $request  Validated name, email, and password.
     * @return RedirectResponse Redirects to the dashboard route.
     */
    public function register(RegisterRequest $request): RedirectResponse
    {
        /** @var array{name: string, email: string, password: string} $data */
        $data = $request->validated();

        $user = User::query()->create([
            'name' => trim($data['name']),
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'role' => UserRole::Student,
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    /**
     * Signs out the current user and redirects to the welcome page.
     *
     * Invalidates the session and regenerates the session token.
     *
     * @param  Request  $request  Current request.
     * @return RedirectResponse Redirects to the welcome route.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('welcome');
    }

    /** Returns whether Google OAuth client credentials are configured. */
    private function googleEnabled(): bool
    {
        return trim((string) config('services.google.client_id')) !== ''
            && trim((string) config('services.google.client_secret')) !== '';
    }
}
