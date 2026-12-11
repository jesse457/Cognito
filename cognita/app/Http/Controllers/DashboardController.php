<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ClassroomAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Redirects each signed-in user to the home page for their role. If a
 * student signed in after entering a class key, the pending key is applied
 * and the student is redirected to the class call.
 */
class DashboardController extends Controller
{
    /**
     * Redirects the signed-in user to their role home page.
     *
     * For a student with a pending join key in the session, this joins the
     * classroom and redirects to the class call with a success flash message.
     * The pending key is removed from the session. If the key is no longer
     * valid, the student is redirected to their home page with an error flash
     * message.
     *
     * @param  Request  $request  Current request and session.
     * @param  ClassroomAccess  $access  Service that joins classrooms and returns role home URLs.
     */
    public function __invoke(Request $request, ClassroomAccess $access): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $pendingKey = $request->session()->pull('pending_join_key');

        if ($user->isStudent() && is_string($pendingKey) && $pendingKey !== '') {
            try {
                $classroom = $access->join($user, $pendingKey);

                return redirect()
                    ->route('call.show', ['classroom' => $classroom->getKey()])
                    ->with('success', 'You have joined '.$classroom->name.'.');
            } catch (ValidationException) {
                return redirect($access->dashboardFor($user))
                    ->with('error', 'That class key is no longer valid. Please ask your instructor for a new class key.');
            }
        }

        return redirect($access->dashboardFor($user));
    }
}
