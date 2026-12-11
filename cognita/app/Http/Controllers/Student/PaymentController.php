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
 * Shows the payment page for one paid course and starts Stripe Checkout or
 * records a bank transfer notice. A student cannot confirm their own
 * payment. The instructor confirms bank transfer payments.
 */
class PaymentController extends Controller
{
    public function __construct(
        private CourseEnrollmentService $enrollments,
    ) {}

    /**
     * Shows the payment page for one paid course, or redirects to the course
     * when the student already has access.
     *
     * Creates an enrollment when the student has none. When Stripe reports a
     * successful checkout return, the checkout session is confirmed through
     * Stripe before the page is shown. Aborts with 404 when the course is
     * free.
     *
     * @param  Request  $request  Request with optional `payment` and `session_id` values from the Stripe return.
     * @param  Course  $course  Course being paid for.
     * @param  CoursePayments  $payments  Service that returns the student payment state.
     * @param  StripePayments  $stripe  Stripe service used to confirm a returned checkout.
     * @return Response|RedirectResponse Inertia response rendering `Student/Payment` with payload keys `course`, `payment`, and `checkout_result`, or a redirect to the course page with a `success` flash message.
     */
    public function show(Request $request, Course $course, CoursePayments $payments, StripePayments $stripe): Response|RedirectResponse
    {
        $this->authorize('view', $course);

        abort_unless($course->requiresPayment(), 404, 'This course is free and does not require payment.');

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
                ->with('success', 'Your payment was confirmed. The course is now unlocked.');
        }

        $course->loadMissing('instructor:id,name');

        return Inertia::render('Student/Payment', [
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'instructor' => $course->instructor?->name,
            ],
            'payment' => $state,
            'checkout_result' => in_array($result, ['success', 'cancelled'], true) ? $result : null,
        ]);
    }

    /**
     * Starts Stripe Checkout for the course and redirects to Stripe.
     *
     * Creates an enrollment when the student has none. When the enrollment is
     * already paid, redirects to the course with a success flash message.
     * Returns an error flash message when Stripe cannot start checkout. Aborts
     * with 422 when the course is free.
     *
     * @param  Request  $request  Current request.
     * @param  Course  $course  Course being paid for.
     * @param  StripePayments  $stripe  Stripe service that starts checkout.
     */
    public function checkout(Request $request, Course $course, StripePayments $stripe): RedirectResponse
    {
        $this->authorize('view', $course);

        abort_unless($course->requiresPayment(), 422, 'This course is free and does not require payment.');

        /** @var User $student */
        $student = $request->user();

        $enrollment = $course->enrollmentFor($student) ?? $this->enrollments->enroll($student, $course);

        if ($enrollment->isPaid()) {
            return to_route('student.courses.show', ['course' => $course->getKey()])
                ->with('success', 'Your payment has already been confirmed.');
        }

        try {
            return redirect()->away($stripe->start($enrollment));
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'We could not start the payment. Please try again. If the problem continues, please contact support.');
        }
    }

    /**
     * Records that the student paid for the course by bank transfer and
     * redirects back with a success flash message.
     *
     * Marks the enrollment as pending payment confirmation in the database.
     * The instructor confirms the payment later. When the enrollment is
     * already paid, redirects to the course with a success flash message.
     * Aborts with 422 when the course is free.
     *
     * @param  Request  $request  Validated optional `payment_reference`.
     * @param  Course  $course  Course being paid for.
     */
    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('view', $course);

        abort_unless($course->requiresPayment(), 422, 'This course is free and does not require payment.');

        /** @var User $student */
        $student = $request->user();

        $enrollment = $course->enrollmentFor($student) ?? $this->enrollments->enroll($student, $course);

        if ($enrollment->isPaid()) {
            return to_route('student.courses.show', ['course' => $course->getKey()])
                ->with('success', 'Your payment has already been confirmed.');
        }

        /** @var array{payment_reference?: string|null} $data */
        $data = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:190'],
        ]);

        $this->enrollments->markPending($enrollment, $data['payment_reference'] ?? null);

        return back()->with('success', 'Thank you. Your instructor will confirm your payment and unlock the course.');
    }
}
