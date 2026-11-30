<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PaymentTransaction;
use App\Models\Payout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripePaymentTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Classroom, 1: User, 2: User, 3: Enrollment} */
    private function paidClassroom(int $priceCents = 4900): array
    {
        $instructor = User::factory()->instructor()->create([
            'stripe_account_id' => 'acct_test',
            'stripe_charges_enabled' => true,
            'stripe_payouts_enabled' => true,
        ]);

        $course = Course::factory()->paid($priceCents)->create([
            'instructor_id' => $instructor->getKey(),
        ]);

        $classroom = Classroom::factory()->forCourse($course)->create();
        $student = User::factory()->student()->create();

        $enrollment = Enrollment::factory()->create([
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
            'payment_status' => 'unpaid',
        ]);

        return [$classroom, $student, $instructor, $enrollment];
    }

    private function pendingTransaction(Enrollment $enrollment, User $instructor): PaymentTransaction
    {
        return PaymentTransaction::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'classroom_id' => $enrollment->classroom_id,
            'student_id' => $enrollment->student_id,
            'instructor_id' => $instructor->getKey(),
            'merchant_reference' => 'card-'.$enrollment->getKey().'-test',
            'amount_cents' => 4900,
            'fee_cents' => 245,
            'net_cents' => 4655,
            'currency' => 'USD',
            'status' => TransactionStatus::Pending,
        ]);
    }

    private function signedWebhook(array $payload): string
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_stripe_test');

        return "t={$timestamp},v1={$signature}";
    }

    public function test_a_student_can_open_the_payment_page_for_an_unpaid_class(): void
    {
        [$classroom, $student] = $this->paidClassroom();

        $this->actingAs($student)
            ->get(route('student.payment.show', ['classroom' => $classroom->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Payment')
                ->where('classroom.id', $classroom->getKey())
                ->where('course.title', $classroom->course->title)
                ->where('payment.status', 'unpaid')
                ->where('payment.checkout_url', route('student.payment.checkout', ['classroom' => $classroom->getKey()]))
                ->where('checkout_result', null)
            );

        $this->actingAs($student)
            ->get(route('student.payment.show', ['classroom' => $classroom->getKey()]).'?payment=cancelled')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('checkout_result', 'cancelled'));
    }

    public function test_a_paid_course_page_redirects_to_the_payment_page(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->paid(7900)->create(['instructor_id' => $instructor->getKey()]);
        $classroom = Classroom::factory()->forCourse($course)->create();
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get(route('community.courses.show', ['course' => $course->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('access_reason', 'enroll')
                ->where('payment.course_payment_url', route('student.course.payment.start', ['course' => $course->getKey()]))
            );

        $this->actingAs($student)
            ->post(route('student.course.payment.start', ['course' => $course->getKey()]))
            ->assertRedirect(route('student.payment.show', ['classroom' => $classroom->getKey()]));

        $this->assertDatabaseHas('enrollments', [
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
            'payment_status' => 'unpaid',
        ]);
    }

    public function test_a_paid_course_without_a_class_creates_one_for_checkout(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->paid(7900)->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();

        $this->assertDatabaseCount('classrooms', 0);

        $response = $this->actingAs($student)
            ->post(route('student.course.payment.start', ['course' => $course->getKey()]));

        $classroom = Classroom::query()->where('course_id', $course->getKey())->firstOrFail();

        $response->assertRedirect(route('student.payment.show', ['classroom' => $classroom->getKey()]));

        $this->assertSame($course->title, $classroom->name);
        $this->assertSame((int) $instructor->getKey(), (int) $classroom->instructor_id);
        $this->assertDatabaseHas('enrollments', [
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
            'payment_status' => 'unpaid',
        ]);
    }

    public function test_the_payment_page_sends_paid_students_back_to_their_class(): void
    {
        [$classroom, $student, , $enrollment] = $this->paidClassroom();

        $enrollment->forceFill(['payment_status' => 'paid'])->save();

        $this->actingAs($student)
            ->get(route('student.payment.show', ['classroom' => $classroom->getKey()]))
            ->assertRedirect(route('student.classes.show', ['classroom' => $classroom->getKey()]));
    }

    public function test_the_success_return_confirms_a_paid_checkout(): void
    {
        [$classroom, $student, $instructor, $enrollment] = $this->paidClassroom();

        $transaction = $this->pendingTransaction($enrollment, $instructor);

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_test_123' => Http::response([
                'id' => 'cs_test_123',
                'payment_status' => 'paid',
                'amount_total' => 4900,
                'metadata' => [
                    'merchant_reference' => $transaction->merchant_reference,
                ],
            ]),
        ]);

        $this->actingAs($student)
            ->get(route('student.payment.show', ['classroom' => $classroom->getKey()]).'?payment=success&session_id=cs_test_123')
            ->assertRedirect(route('student.classes.show', ['classroom' => $classroom->getKey()]));

        $this->assertTrue($enrollment->fresh()->isPaid());
        $this->assertSame(TransactionStatus::Succeeded, $transaction->fresh()->status);
    }

    public function test_checkout_collects_the_payment_on_the_platform_account(): void
    {
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_123',
                'url' => 'https://checkout.stripe.test/cs_test_123',
            ]),
        ]);

        [$classroom, $student, $instructor] = $this->paidClassroom();

        $this->actingAs($student)
            ->get(route('student.classes.show', ['classroom' => $classroom->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('payment.required', true)
                ->where('payment.checkout_url', route('student.payment.checkout', ['classroom' => $classroom->getKey()]))
            );

        $this->actingAs($student)
            ->post(route('student.payment.checkout', ['classroom' => $classroom->getKey()]))
            ->assertRedirect('https://checkout.stripe.test/cs_test_123');

        $this->assertDatabaseHas('payment_transactions', [
            'enrollment_id' => $classroom->enrollments()->firstOrFail()->getKey(),
            'instructor_id' => $instructor->getKey(),
            'amount_cents' => 4900,
            'fee_cents' => 245,
            'net_cents' => 4655,
            'currency' => 'USD',
            'status' => 'pending',
        ]);

        Http::assertSent(function ($request) use ($instructor, $classroom): bool {
            parse_str($request->body(), $data);
            $return = route('student.payment.show', ['classroom' => $classroom->getKey()]);

            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && data_get($data, 'payment_intent_data.transfer_data.destination') === null
                && data_get($data, 'payment_intent_data.application_fee_amount') === null
                && (int) data_get($data, 'line_items.0.price_data.unit_amount') === 4900
                && data_get($data, 'metadata.instructor_id') === (string) $instructor->getKey()
                && data_get($data, 'success_url') === $return.'?payment=success&session_id={CHECKOUT_SESSION_ID}'
                && data_get($data, 'cancel_url') === $return.'?payment=cancelled';
        });
    }

    public function test_the_webhook_marks_the_enrollment_paid(): void
    {
        [$classroom, $student, $instructor, $enrollment] = $this->paidClassroom();

        $transaction = $this->pendingTransaction($enrollment, $instructor);

        $payload = [
            'id' => 'evt_test',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_123',
                    'amount_total' => 4900,
                    'currency' => 'usd',
                    'payment_intent' => 'pi_test_123',
                    'metadata' => [
                        'merchant_reference' => $transaction->merchant_reference,
                    ],
                ],
            ],
        ];

        $this->call(
            'POST',
            '/webhooks/stripe',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => $this->signedWebhook($payload),
            ],
            json_encode($payload, JSON_THROW_ON_ERROR),
        )->assertNoContent();

        $this->assertSame(TransactionStatus::Succeeded, $transaction->fresh()->status);
        $this->assertSame('cs_test_123', $transaction->fresh()->reference);

        $enrollment->refresh();

        $this->assertTrue($enrollment->isPaid());
        $this->assertSame(4900, (int) $enrollment->amount_paid_cents);
        $this->assertSame('pi_test_123', $enrollment->payment_reference);
        $this->assertNotNull($enrollment->paid_at);
        $this->assertSame(4655, (int) $instructor->fresh()->balanceInt);

        $this->actingAs($student)
            ->get(route('student.classes.show', ['classroom' => $classroom->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('payment.can_access', true)
                ->where('payment.status', 'paid')
            );
    }

    public function test_an_invalid_webhook_signature_is_rejected(): void
    {
        [$classroom, , $instructor, $enrollment] = $this->paidClassroom();

        $transaction = $this->pendingTransaction($enrollment, $instructor);

        $this->postJson('/webhooks/stripe', [
            'id' => 'evt_test',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_123']],
        ], ['Stripe-Signature' => 't=1,v1=not-a-signature'])->assertStatus(400);

        $this->assertSame(TransactionStatus::Pending, $transaction->fresh()->status);
        $this->assertFalse($enrollment->fresh()->isPaid());
        $this->assertFalse($classroom->hasPaidAccess($enrollment->student));
    }

    public function test_an_instructor_can_connect_a_stripe_account(): void
    {
        Http::fake([
            'https://api.stripe.com/v2/core/accounts' => Http::response(['id' => 'acct_new']),
            'https://api.stripe.com/v2/core/account_links' => Http::response([
                'url' => 'https://connect.stripe.test/onboarding',
            ]),
        ]);

        $instructor = User::factory()->instructor()->create();

        $this->actingAs($instructor)
            ->post(route('instructor.payouts.onboarding'))
            ->assertRedirect('https://connect.stripe.test/onboarding');

        $this->assertSame('acct_new', $instructor->fresh()->stripe_account_id);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v2/core/account_links'
            && data_get($request->data(), 'account') === 'acct_new'
        );

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v2/core/accounts'
            && data_get($request->data(), 'defaults.responsibilities.losses_collector') === 'stripe'
            && data_get($request->data(), 'configuration.recipient.capabilities.stripe_balance.stripe_transfers.requested') === true
        );
    }

    public function test_the_payout_page_shows_balance_and_withdrawal_history(): void
    {
        [$classroom, , $instructor, $enrollment] = $this->paidClassroom();
        $student = User::factory()->student()->create(['name' => 'Ada Lovelace']);

        PaymentTransaction::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
            'instructor_id' => $instructor->getKey(),
            'merchant_reference' => 'card-'.$enrollment->getKey().'-paid',
            'reference' => 'cs_test_paid',
            'amount_cents' => 4900,
            'fee_cents' => 245,
            'net_cents' => 4655,
            'currency' => 'USD',
            'status' => TransactionStatus::Succeeded,
        ]);

        $instructor->deposit(4655);
        $instructor->withdraw(1000);

        $payout = Payout::query()->create([
            'instructor_id' => $instructor->getKey(),
            'amount_cents' => 1000,
            'currency' => 'USD',
            'status' => Payout::STATUS_PAID,
            'reference' => 'tr_test_old',
            'paid_at' => now(),
        ]);

        $this->actingAs($instructor)
            ->get(route('instructor.payouts'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Payouts')
                ->where('stripe.connected', true)
                ->where('totals.gross_cents', 4900)
                ->where('totals.fees_cents', 245)
                ->where('totals.net_cents', 4655)
                ->where('totals.available_cents', 3655)
                ->where('totals.currency', 'USD')
                ->has('transactions', 1)
                ->where('transactions.0.student', 'Ada Lovelace')
                ->has('payouts', 1)
                ->where('payouts.0.id', $payout->getKey())
                ->where('payouts.0.status', 'paid')
                ->where('payouts.0.reference', 'tr_test_old')
            );

        $this->actingAs(User::factory()->student()->create())
            ->get(route('instructor.payouts'))
            ->assertForbidden();
    }

    public function test_an_instructor_can_withdraw_available_earnings(): void
    {
        Http::fake([
            'https://api.stripe.com/v1/transfers' => Http::response(['id' => 'tr_test_new']),
        ]);

        [$classroom, , $instructor, $enrollment] = $this->paidClassroom();
        $student = User::factory()->student()->create();

        PaymentTransaction::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
            'instructor_id' => $instructor->getKey(),
            'merchant_reference' => 'card-'.$enrollment->getKey().'-paid',
            'amount_cents' => 4900,
            'fee_cents' => 245,
            'net_cents' => 4655,
            'currency' => 'USD',
            'status' => TransactionStatus::Succeeded,
        ]);

        $instructor->deposit(4655);

        $this->actingAs($instructor)
            ->post(route('instructor.payouts.withdraw'), ['amount' => '46.55'])
            ->assertRedirect(route('instructor.payouts'));

        $this->assertSame(0, (int) $instructor->fresh()->balanceInt);

        $this->assertDatabaseHas('payouts', [
            'instructor_id' => $instructor->getKey(),
            'amount_cents' => 4655,
            'currency' => 'USD',
            'status' => Payout::STATUS_PAID,
            'reference' => 'tr_test_new',
        ]);

        Http::assertSent(function ($request) use ($instructor): bool {
            parse_str($request->body(), $data);

            return $request->url() === 'https://api.stripe.com/v1/transfers'
                && (int) data_get($data, 'amount') === 4655
                && data_get($data, 'currency') === 'usd'
                && data_get($data, 'destination') === $instructor->stripe_account_id
                && data_get($data, 'metadata.instructor_id') === (string) $instructor->getKey();
        });
    }

    public function test_a_withdrawal_cannot_exceed_the_available_balance(): void
    {
        Http::fake();

        [$classroom, , $instructor, $enrollment] = $this->paidClassroom();
        $student = User::factory()->student()->create();

        PaymentTransaction::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
            'instructor_id' => $instructor->getKey(),
            'merchant_reference' => 'card-'.$enrollment->getKey().'-paid',
            'amount_cents' => 4900,
            'fee_cents' => 245,
            'net_cents' => 4655,
            'currency' => 'USD',
            'status' => TransactionStatus::Succeeded,
        ]);

        $instructor->deposit(4655);
        $instructor->withdraw(4655);

        Payout::query()->create([
            'instructor_id' => $instructor->getKey(),
            'amount_cents' => 4655,
            'currency' => 'USD',
            'status' => Payout::STATUS_PAID,
            'reference' => 'tr_test_done',
            'paid_at' => now(),
        ]);

        $this->actingAs($instructor)
            ->post(route('instructor.payouts.withdraw'), ['amount' => '1.00'])
            ->assertRedirect()
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('payouts', 1);
        Http::assertNothingSent();
    }
}
