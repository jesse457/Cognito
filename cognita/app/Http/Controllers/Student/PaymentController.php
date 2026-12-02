<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\CourseEnrollmentService;
use App\Services\CoursePayments;
use App\Services\StripePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * A student's payment page for one course.
 *
 * The page offers Stripe Checkout and, for bank transfers, the "I have paid"
 * notice. The student cannot confirm their own payment; the notice only moves
 * the enrollment to `pending`. The instructor confirms it from the roster.
 */
class PaymentController extends Controller
{
    public function __construct(
        private CourseEnrollmentService $enrollments,
    ) {}

    public function show(Request $request, Course $course, CoursePayments $payments, StripePayments $stripe): Response|RedirectResponse
    {
        $this->authorize('view', $course);

        abort_unless($course->requiresPayment(), 404, 'This course is free.');

        /** @var User $student */
        $student = $request->user();

        $enrollment = $course->enrollmentFor($student) ?? $this->enrollments->enroll($student, $course);
        $state = $payments->stateFor($course, $student);
        $result = $request->query('payment');

        if (! $state['can_access'] && $result === 'success' && $stripe->configured()) {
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

                $state = $payments->stateFor($course, $student);
            }
        }

        if ($state['can_access']) {
            return to_route('student.courses.show', ['course' => $course->getKey()])
                ->with('success', 'Your payment is confirmed. The course is unlocked.');
        }

        $course->loadMissing('instructor:id,name');

        return Inertia::render('Student/Payment', [
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'instructor' => $course->instructor?->name,
                'url' => route('student.courses.show', ['course' => $course->getKey()]),
            ],
            'payment' => $state,
            'checkout_result' => in_array($result, ['success', 'cancelled'], true) ? $result : null,
        ]);
    }

    public function checkout(Request $request, Course $course, StripePayments $stripe): RedirectResponse
    {
        $this->authorize('view', $course);

        abort_unless($course->requiresPayment(), 422, 'This course is free.');

        /** @var User $student */
        $student = $request->user();

        $enrollment = $course->enrollmentFor($student) ?? $this->enrollments->enroll($student, $course);

        if ($enrollment->isPaid()) {
            return to_route('student.courses.show', ['course' => $course->getKey()])
                ->with('success', 'Your payment is already confirmed.');
        }

        try {
            return redirect()->away($stripe->start($enrollment));
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $exception->getMessage());
        }
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('view', $course);

        abort_unless($course->requiresPayment(), 422, 'This course is free.');

        /** @var User $student */
        $student = $request->user();

        $enrollment = $course->enrollmentFor($student) ?? $this->enrollments->enroll($student, $course);

        if ($enrollment->isPaid()) {
            return to_route('student.courses.show', ['course' => $course->getKey()])
                ->with('success', 'Your payment is already confirmed.');
        }

        /** @var array{payment_reference?: string|null} $data */
        $data = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:190'],
        ]);

        $this->enrollments->markPending($enrollment, $data['payment_reference'] ?? null);

        return back()->with('success', 'Thanks. Your instructor will confirm the payment and unlock the course.');
    }
}
