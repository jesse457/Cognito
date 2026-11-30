<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\PaymentStatus;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\CoursePayments;
use App\Services\StripePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * A student's payment page for one class.
 *
 * The page offers Stripe Checkout and, for bank transfers, the "I have paid"
 * notice. The student cannot confirm their own payment; the notice only moves
 * the membership to `pending`. The instructor confirms it from the class
 * roster, and only that confirmation unlocks the live room.
 */
class PaymentController extends Controller
{
    /** Send a student from a course page to the class page where they can pay. */
    public function startCourse(Request $request, Course $course): RedirectResponse
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('view', $course);

        abort_unless($course->requiresPayment(), 422, 'This course is free.');

        $enrollments = Enrollment::query()
            ->where('student_id', $student->getKey())
            ->whereHas('classroom', fn ($query) => $query->where('course_id', $course->getKey()))
            ->with('classroom')
            ->get();

        $enrollment = $enrollments->first(fn (Enrollment $row): bool => ! $row->isPaid());

        if ($enrollment === null) {
            $paid = $enrollments->first();

            if ($paid !== null) {
                return to_route('student.classes.show', ['classroom' => $paid->classroom_id])
                    ->with('success', 'Your payment is already confirmed.');
            }

            $classroom = Classroom::query()->firstOrCreate(
                ['course_id' => $course->getKey()],
                [
                    'instructor_id' => $course->instructor_id,
                    'name' => $course->title,
                ],
            );

            $enrollment = Enrollment::query()->create([
                'classroom_id' => $classroom->getKey(),
                'student_id' => $student->getKey(),
                'payment_status' => PaymentStatus::Unpaid,
            ]);
        }

        return to_route('student.payment.show', ['classroom' => $enrollment->classroom_id]);
    }

    public function show(Request $request, Classroom $classroom, CoursePayments $payments, StripePayments $stripe): Response|RedirectResponse
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('reportPayment', $classroom);

        abort_unless($classroom->requiresPayment(), 404, 'This class belongs to a free course.');

        $enrollment = $classroom->enrollmentFor($student);

        abort_if($enrollment === null, 403, 'Join this class with its key first.');

        $payment = $payments->stateFor($classroom, $student);
        $result = $request->query('payment');

        if (! $payment['can_access'] && $result === 'success' && $stripe->configured()) {
            $sessionId = (string) $request->query('session_id', '');

            if ($sessionId === '') {
                $sessionId = (string) (PaymentTransaction::query()
                    ->where('enrollment_id', $enrollment->getKey())
                    ->where('status', TransactionStatus::Pending)
                    ->latest()
                    ->value('reference') ?? '');
            }

            if ($sessionId !== '') {
                try {
                    $stripe->confirmCheckout($sessionId);
                } catch (Throwable $exception) {
                    report($exception);
                }

                $payment = $payments->stateFor($classroom, $student);
            }
        }

        if ($payment['can_access']) {
            return to_route('student.classes.show', ['classroom' => $classroom->getKey()])
                ->with('success', 'Your payment is confirmed. The live room is unlocked.');
        }

        $classroom->loadMissing(['course', 'instructor']);

        $course = $classroom->course;

        abort_if($course === null, 404, 'This class is not attached to a course.');

        return Inertia::render('Student/Payment', [
            'classroom' => [
                'id' => (int) $classroom->getKey(),
                'name' => $classroom->name,
                'course' => $course->title,
                'instructor' => $classroom->instructor?->name ?? $course->instructor?->name,
                'url' => route('student.classes.show', ['classroom' => $classroom->getKey()]),
            ],
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'url' => route('community.courses.show', ['course' => $course->getKey()]),
            ],
            'payment' => $payment,
            'checkout_result' => in_array($result, ['success', 'cancelled'], true) ? $result : null,
        ]);
    }

    public function checkout(Request $request, Classroom $classroom, StripePayments $stripe): RedirectResponse
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('reportPayment', $classroom);

        abort_unless($classroom->requiresPayment(), 422, 'This class belongs to a free course.');

        $enrollment = $classroom->enrollmentFor($student);

        abort_if($enrollment === null, 403, 'Join this class with its key first.');

        if ($enrollment->isPaid()) {
            return back()->with('success', 'Your payment is already confirmed.');
        }

        try {
            return redirect()->away($stripe->start($enrollment));
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $exception->getMessage());
        }
    }

    public function store(Request $request, Classroom $classroom): RedirectResponse
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('reportPayment', $classroom);

        abort_unless($classroom->requiresPayment(), 422, 'This class belongs to a free course.');

        $enrollment = $classroom->enrollmentFor($student);

        abort_if($enrollment === null, 403, 'Join this class with its key first.');

        if ($enrollment->isPaid()) {
            return back()->with('success', 'Your payment is already confirmed.');
        }

        /** @var array{payment_reference?: string|null} $data */
        $data = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:190'],
        ]);

        $enrollment->forceFill([
            'payment_status' => PaymentStatus::Pending,
            'payment_reference' => $data['payment_reference'] ?? $enrollment->payment_reference,
        ])->save();

        return back()->with('success', 'Thanks. Your instructor will confirm the payment and unlock the live room.');
    }
}
