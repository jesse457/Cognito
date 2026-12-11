<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;

/**
 * Returns the payment state of a course for display in the browser.
 *
 * Enrollment gives a student access to the course page. This service also reports whether lessons are open, what the course costs, and which payment actions the page should show while payment is outstanding.
 */
class CoursePayments
{
    /**
     * Returns the payment state for a course and student. Reads the enrollment from the database if a student is given.
     *
     * @return array{
     *     required: bool,
     *     enrolled: bool,
     *     can_access: bool,
     *     status: string,
     *     status_label: string,
     *     price_cents: int,
     *     currency: string,
     *     price_label: string|null,
     *     payment_url: string|null,
     *     payment_instructions: string|null,
     *     reference: string|null,
     *     paid_at: string|null,
     *     course_id: int|null,
     *     can_checkout: bool
     * }
     */
    public function stateFor(Course $course, ?User $student): array
    {
        $enrollment = $student === null ? null : $course->enrollmentFor($student);
        $required = $course->requiresPayment();
        $status = $this->status($required, $enrollment);

        return [
            'required' => $required,
            'enrolled' => $enrollment !== null,
            'can_access' => $enrollment?->grantsAccess() ?? false,
            'status' => $status->value,
            'status_label' => $status->label(),
            'price_cents' => (int) $course->price_cents,
            'currency' => ($course->currency ?? Currency::USD)->value,
            'price_label' => $required ? $course->priceLabel() : null,
            'payment_url' => $required ? $course->payment_url : null,
            'payment_instructions' => $required ? $course->payment_instructions : null,
            'reference' => $enrollment?->payment_reference,
            'paid_at' => $enrollment?->paid_at?->toIso8601String(),
            'course_id' => (int) $course->getKey(),
            'can_checkout' => $required
                && $student !== null
                && $enrollment !== null
                && ! $status->isPaid()
                && (int) $course->price_cents > 0,
        ];
    }

    /** Returns the payment state for a classroom page. A classroom without a course is treated as free. */
    public function stateForClassroom(Classroom $classroom, ?User $student): array
    {
        if ($classroom->course === null) {
            return [
                'required' => false,
                'enrolled' => true,
                'can_access' => true,
                'status' => PaymentStatus::Free->value,
                'status_label' => PaymentStatus::Free->label(),
                'price_cents' => 0,
                'currency' => Currency::USD->value,
                'price_label' => null,
                'payment_url' => null,
                'payment_instructions' => null,
                'reference' => null,
                'paid_at' => null,
                'course_id' => null,
                'can_checkout' => false,
            ];
        }

        return $this->stateFor($classroom->course, $student);
    }

    /** Returns the payment status to show for an enrollment. If payment is not required, returns the enrollment payment status or free. If payment is required and there is no enrollment, returns unpaid. */
    public function status(bool $required, ?Enrollment $enrollment): PaymentStatus
    {
        if (! $required) {
            return $enrollment?->payment_status ?? PaymentStatus::Free;
        }

        if ($enrollment === null || $enrollment->payment_status === PaymentStatus::Free) {
            return PaymentStatus::Unpaid;
        }

        return $enrollment->payment_status;
    }
}
