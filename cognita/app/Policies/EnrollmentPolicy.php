<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Enrollment;
use App\Models\User;

/** Defines authorization for viewing an enrollment and for reporting or confirming payment for it. */
class EnrollmentPolicy
{
    /** Determines whether the user may view the enrollment. */
    public function view(User $actor, Enrollment $enrollment): bool
    {
        return $actor->is($enrollment->student)
            || ($enrollment->course !== null && (int) $enrollment->course->instructor_id === (int) $actor->getKey())
            || $actor->isAdmin();
    }

    /** Determines whether the user may report payment for the enrollment. */
    public function reportPayment(User $actor, Enrollment $enrollment): bool
    {
        return $actor->is($enrollment->student)
            && $actor->hasPermission(Permission::Learn)
            && $enrollment->course?->requiresPayment() === true;
    }

    /** Determines whether the user may confirm payment for the enrollment. */
    public function confirmPayment(User $actor, Enrollment $enrollment): bool
    {
        return $actor->hasPermission(Permission::ConfirmPayments)
            && $enrollment->course !== null
            && (int) $enrollment->course->instructor_id === (int) $actor->getKey();
    }
}
