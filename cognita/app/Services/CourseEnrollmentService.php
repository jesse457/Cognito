<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;

/**
 * Creates and updates a student's place in a course.
 *
 * Free courses become active immediately. Paid courses also get an active
 * enrollment so the student can see the payment page, but lessons stay locked
 * until the payment status reaches `paid`.
 */
class CourseEnrollmentService
{
    public function enroll(User $student, Course $course): Enrollment
    {
        $enrollment = Enrollment::query()->firstOrCreate(
            [
                'course_id' => $course->getKey(),
                'student_id' => $student->getKey(),
            ],
            [
                'status' => EnrollmentStatus::Active,
                'payment_status' => $course->requiresPayment()
                    ? PaymentStatus::Unpaid
                    : PaymentStatus::Free,
                'enrolled_at' => now(),
            ],
        );

        if ($course->requiresPayment() && $enrollment->payment_status === PaymentStatus::Free) {
            $enrollment->forceFill(['payment_status' => PaymentStatus::Unpaid])->save();
        }

        return $enrollment;
    }

    public function markPending(Enrollment $enrollment, ?string $reference = null): void
    {
        if ($enrollment->isPaid()) {
            return;
        }

        $enrollment->forceFill([
            'payment_status' => PaymentStatus::Pending,
            'payment_reference' => $reference ?? $enrollment->payment_reference,
        ])->save();
    }

    public function markPaid(Enrollment $enrollment, ?int $amountCents = null, ?string $reference = null): void
    {
        $enrollment->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'amount_paid_cents' => $amountCents ?? $enrollment->amount_paid_cents,
            'paid_at' => $enrollment->paid_at ?? now(),
            'payment_reference' => $reference ?? $enrollment->payment_reference,
        ])->save();
    }
}
