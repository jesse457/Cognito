<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Handles the forgotten-password flow with the framework password broker.
 *
 * The broker stores a hashed, expiring token in the password_reset_tokens
 * table. No application model of its own is required. The same broker token
 * is used by the instructor invitation email, so an invited instructor sets
 * their first password through the standard reset screen.
 */
class PasswordResetController extends Controller
{
    /**
     * Shows the form that requests a password reset link.
     *
     * @param  Request  $request  Current request.
     * @return Response Inertia response rendering `Auth/ForgotPassword` with the broker `status` message, when one exists.
     */
    public function request(Request $request): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Emails a password reset link to the given address.
     *
     * The broker writes the token to the database and sends the framework
     * reset notification. The response is always generic so it does not reveal
     * whether an account exists.
     *
     * @param  Request  $request  Request with an `email` value.
     * @return RedirectResponse Redirects back with a `status` message or an `email` validation error.
     */
    public function email(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
    }

    /**
     * Shows the form for choosing a new password.
     *
     * @param  Request  $request  Request with the reset `token` and optional `email` query values.
     * @param  string  $token  The reset token from the emailed link.
     * @return Response Inertia response rendering `Auth/ResetPassword` with the token, email, and any broker `status` message.
     */
    public function reset(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Validates the reset token, saves the new password, and signs the user in.
     *
     * @param  Request  $request  Request with `token`, `email`, `password`, and `password_confirmation` values.
     * @return RedirectResponse Redirects to the dashboard on success, or back with an `email` validation error.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var array{token: string, email: string, password: string} $data */
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset($data, function (User $user, string $password) use ($request): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            Auth::login($user);

            $request->session()->regenerate();
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('dashboard')->with('status', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
    }
}
