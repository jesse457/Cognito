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
 * The payment side of a course, in the shape the browser needs.
 *
 * Enrollment gets a student into the course page. This service answers the
 * second question: are the lessons open, what does the course cost, and what
 * should the page show while payment is still outstanding?
 */
class CoursePayments
{
    /**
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
     *     enroll_url: string|null,
     *     payment_page_url: string|null,
     *     submit_url: string|null,
     *     checkout_url: string|null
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
            'enroll_url' => $student !== null && $enrollment === null
                ? route('student.courses.enroll', ['course' => $course->getKey()])
                : null,
            'payment_page_url' => $required && $student !== null && $enrollment !== null && ! $status->isPaid()
                ? route('student.payment.show', ['course' => $course->getKey()])
                : null,
            'submit_url' => $required && $student !== null && $enrollment !== null && ! $status->isPaid()
                ? route('student.payment.store', ['course' => $course->getKey()])
                : null,
            'checkout_url' => $required
                && $student !== null
                && $enrollment !== null
                && ! $status->isPaid()
                && (int) $course->price_cents > 0
                ? route('student.payment.checkout', ['course' => $course->getKey()])
                : null,
        ];
    }

    /** The class page's payment state; classes without a course are free. */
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
                'enroll_url' => null,
                'payment_page_url' => null,
                'submit_url' => null,
                'checkout_url' => null,
            ];
        }

        return $this->stateFor($classroom->course, $student);
    }

    /** The payment state of the caller's enrollment, or the guest's view. */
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
