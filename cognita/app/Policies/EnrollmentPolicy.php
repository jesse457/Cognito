<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Enrollment;
use App\Models\User;

/** A student's own course enrollment and the payment that unlocks it. */
class EnrollmentPolicy
{
    public function view(User $actor, Enrollment $enrollment): bool
    {
        return $actor->is($enrollment->student)
            || ($enrollment->course !== null && (int) $enrollment->course->instructor_id === (int) $actor->getKey())
            || $actor->isAdmin();
    }

    public function reportPayment(User $actor, Enrollment $enrollment): bool
    {
        return $actor->is($enrollment->student)
            && $actor->hasPermission(Permission::Learn)
            && $enrollment->course?->requiresPayment() === true;
    }

    public function confirmPayment(User $actor, Enrollment $enrollment): bool
    {
        return $actor->hasPermission(Permission::ConfirmPayments)
            && $enrollment->course !== null
            && (int) $enrollment->course->instructor_id === (int) $actor->getKey();
    }
}
