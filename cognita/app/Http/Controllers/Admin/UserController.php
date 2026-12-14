<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserRoleRequest;
use App\Models\User;
use App\Notifications\InstructorInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lists user accounts for administrators and handles changing a user role
 * or deleting an account. Administrators do not edit other users classes
 * or courses through this controller.
 */
class UserController extends Controller
{
    /**
     * Lists user accounts, optionally filtered by a search term and a role.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with optional `search` and `role` query values.
     * @return Response Inertia response rendering `Admin/Users` with payload keys `users` and `filters`. `users` is a paginator of id, name, email, role, and created_at values. `filters` contains `search` and `role`.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');

        $users = User::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';

                $query->where(function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                });
            })
            ->when(in_array($role, UserRole::assignable(), true), fn ($query) => $query->where('role', $role))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'created_at' => $user->created_at?->toDateString(),
                'invited_at' => $user->invited_at?->toDateString(),
            ]);

        return Inertia::render('Admin/Users', [
            'users' => $users,
            'stats' => [
                'total' => User::query()->count(),
                'admins' => User::query()->where('role', UserRole::Admin->value)->count(),
                'instructors' => User::query()->where('role', UserRole::Instructor->value)->count(),
                'students' => User::query()->where('role', UserRole::Student->value)->count(),
            ],
            'filters' => ['search' => $search, 'role' => $role],
        ]);
    }

    /**
     * Invites a new instructor by creating an account and emailing a link to
     * set a password.
     *
     * Creates the instructor record and a password reset token, then sends the
     * invitation notification. The account cannot be signed in to until the
     * instructor sets a password from the emailed link.
     *
     * @param  Request  $request  Request with `name` and `email` values.
     * @return RedirectResponse Redirects back with a `success` flash message naming the invited email.
     */
    public function invite(Request $request): RedirectResponse
    {
        $this->authorize('invite', User::class);

        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);

        /** @var array{name: string, email: string} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ]);

        $instructor = User::query()->create([
            'name' => trim($data['name']),
            'email' => $data['email'],
            'password' => Str::password(40),
            'role' => UserRole::Instructor,
            'status' => UserStatus::Active,
        ]);

        $instructor->forceFill([
            'email_verified_at' => now(),
            'invited_at' => now(),
        ])->save();

        $token = Password::broker()->createToken($instructor);

        $instructor->notify(new InstructorInvitation($token, (string) $request->user()?->name));

        return back()->with('success', 'An invitation was sent to '.$instructor->email.'.');
    }

    /**
     * Resends the invitation email to an invited instructor.
     *
     * Creates a fresh password reset token, updates the invitation time, and
     * queues the invitation notification. Only instructors who were invited
     * through this screen can be resent an invitation.
     *
     * @param  Request  $request  Current request.
     * @param  User  $user  User whose invitation is resent.
     * @return RedirectResponse Redirects back with a `success` flash message naming the invited email.
     */
    public function resendInvitation(Request $request, User $user): RedirectResponse
    {
        $this->authorize('resendInvitation', $user);

        $token = Password::broker()->createToken($user);

        $user->forceFill(['invited_at' => now()])->save();

        $user->notify(new InstructorInvitation($token, (string) $request->user()?->name));

        return back()->with('success', 'An invitation was resent to '.$user->email.'.');
    }

    /**
     * Changes the role of one user and redirects back with a success flash
     * message.
     *
     * Writes the user roles in the database.
     *
     * @param  UpdateUserRoleRequest  $request  Validated new role.
     * @param  User  $user  User whose role is changed.
     * @return RedirectResponse Redirects back with a `success` flash message naming the user and the new role label.
     */
    public function updateRole(UpdateUserRoleRequest $request, User $user): RedirectResponse
    {
        $this->authorize('updateRole', $user);

        /** @var array{role: string} $data */
        $data = $request->validated();

        $user->syncRoles(UserRole::from($data['role'])->provision());

        return back()->with('success', $user->name.' now has the role of '.UserRole::from($data['role'])->label().'.');
    }

    /**
     * Deletes one user account and redirects back with a success flash
     * message.
     *
     * Deletes the user record in the database.
     *
     * @param  Request  $request  Current request.
     * @param  User  $user  User to delete.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $user->delete();

        return back()->with('success', 'The account was deleted.');
    }
}
