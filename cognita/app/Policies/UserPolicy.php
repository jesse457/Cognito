<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;

/** Defines authorization for account administration and for access to the admin, instructor and student dashboards. */
class UserPolicy
{
    /** Determines whether the user may view any users. */
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(Permission::ManageUsers);
    }

    /** Determines whether the user may invite a new instructor account. */
    public function invite(User $actor): bool
    {
        return $actor->hasPermission(Permission::ManageUsers);
    }

    /** Determines whether a previously sent instructor invitation may be resent. */
    public function resendInvitation(User $actor, User $target): bool
    {
        return $actor->hasPermission(Permission::ManageUsers)
            && $target->isInstructor()
            && $target->invited_at !== null;
    }

    /** Determines whether the user may view the target user. */
    public function view(User $actor, User $target): bool
    {
        return $actor->isAdmin() || $actor->is($target);
    }

    /** Determines whether the user may update the role of the target user. */
    public function updateRole(User $actor, User $target): bool
    {
        return $actor->hasPermission(Permission::ManageUsers) && ! $actor->is($target);
    }

    /** Determines whether the user may delete the target user. */
    public function delete(User $actor, User $target): bool
    {
        if (! $actor->hasPermission(Permission::ManageUsers) || $actor->is($target)) {
            return false;
        }

        return ! ($target->isAdmin() && User::query()->where('role', UserRole::Admin->value)->count() <= 1);
    }

    /** Determines whether the user may view the admin console. */
    public function viewAdminConsole(User $actor): bool
    {
        return $actor->hasPermission(Permission::ViewAdminConsole);
    }

    /** Determines whether the user may view the instructor dashboard. */
    public function viewInstructorDashboard(User $actor): bool
    {
        return $actor->isInstructor();
    }

    /** Determines whether the user may view the student dashboard. */
    public function viewStudentDashboard(User $actor): bool
    {
        return $actor->isStudent();
    }
}
