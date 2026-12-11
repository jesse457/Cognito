<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;

/**
 * Creates and updates a student's enrollment in a course.
 *
 * A free course enrollment becomes active immediately. A paid course also receives an active enrollment so that the student can see the payment page. Lessons remain locked until the payment status is paid.
 */
class CourseEnrollmentService
{
    /** Creates an enrollment for the student in the course if one does not already exist, and returns it. If the course requires payment and the existing enrollment has the free payment status, updates the payment status to unpaid in the database. */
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

    /** Sets the payment status of an enrollment to pending in the database. Does nothing if the enrollment is already paid. */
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

    /** Sets the payment status of an enrollment to paid in the database and records the payment amount, payment time and payment reference. */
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
