<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Records how an instructor confirms or changes a student payment for a
 * paid course. Joining a paid course with a class key creates an unpaid
 * enrollment. This controller updates its payment status.
 */
class PaymentController extends Controller
{
    /**
     * Sets the payment status for one student in a paid course and redirects
     * back with a success flash message.
     *
     * Creates the enrollment when needed and writes its payment status,
     * amount, payment date, and reference in the database. Aborts with 404
     * when the classroom has no course and with 422 when the course is free.
     *
     * @param  Request  $request  Validated payment status and optional amount and reference.
     * @param  Classroom  $classroom  Classroom that links the student to the course.
     * @param  User  $student  Student whose payment status is changed.
     * @return RedirectResponse Redirects back with a `success` flash message for the new status.
     */
    public function update(Request $request, Classroom $classroom, User $student): RedirectResponse
    {
        $this->authorize('confirmPayments', $classroom);

        $course = $classroom->course;
        abort_if($course === null, 404, 'This class does not belong to a course.');
        abort_unless($course->requiresPayment(), 422, 'This course is free and does not require payment.');

        $enrollment = $course->enrollments()->firstOrCreate(
            ['student_id' => $student->getKey()],
            [
                'status' => EnrollmentStatus::Active,
                'payment_status' => PaymentStatus::Unpaid,
                'enrolled_at' => now(),
            ],
        );

        /** @var array{payment_status: string, amount_paid_cents?: int|null, payment_reference?: string|null} $data */
        $data = $request->validate([
            'payment_status' => ['required', 'string', Rule::in(PaymentStatus::assignable())],
            'amount_paid_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'payment_reference' => ['nullable', 'string', 'max:190'],
        ]);

        $status = PaymentStatus::from($data['payment_status']);
        $paid = $status->isPaid();

        $enrollment->forceFill([
            'payment_status' => $status,
            'amount_paid_cents' => $paid
                ? (int) ($data['amount_paid_cents'] ?? $course->price_cents)
                : 0,
            'paid_at' => $paid ? ($enrollment->paid_at ?? now()) : null,
            'payment_reference' => $data['payment_reference'] ?? $enrollment->payment_reference,
        ])->save();

        $message = match ($status) {
            PaymentStatus::Paid => 'The payment was confirmed. '.$student->name.' can now open the course and join the live room.',
            PaymentStatus::Pending => 'The payment is now marked as awaiting confirmation.',
            PaymentStatus::Unpaid => 'The payment status was removed. The course and live room are now locked for '.$student->name.'.',
            PaymentStatus::Free => 'The payment status was cleared.',
        };

        return back()->with('success', $message);
    }
}
