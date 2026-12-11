<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\TransactionStatus;
use App\Models\Enrollment;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Handles card payments and instructor withdrawals through Stripe.
 *
 * Stripe Checkout collects each sale in the platform Stripe account. The platform fee is recorded, and the instructor share is recorded in the instructor wallet. A withdrawal sends the instructor share to the instructor connected Stripe account as a transfer. This service makes HTTP requests to Stripe and writes payment records to the database.
 */
class StripePayments
{
    /** Returns whether a Stripe secret key is configured. */
    public function configured(): bool
    {
        return filled(config('payments.stripe.secret'));
    }

    /** Creates a pending payment transaction in the database and opens a Stripe Checkout Session over HTTP. Returns the Checkout URL for the student. Updates the transaction in the database with the Stripe session data. Throws an exception if Stripe is not configured, the course has no instructor or price, or Stripe returns an error. */
    public function start(Enrollment $enrollment): string
    {
        $this->assertConfigured();

        $enrollment->loadMissing(['course.instructor', 'student']);

        $course = $enrollment->course;
        $instructor = $course?->instructor;

        if ($course === null || $instructor === null) {
            throw new RuntimeException('This course is not attached to an instructor who can receive payments.');
        }

        $amount = (int) $course->price_cents;

        if ($amount <= 0) {
            throw new RuntimeException('This course does not have a price to charge.');
        }

        $fee = $this->fee($amount);
        $currency = Str::lower(($course->currency?->value ?? 'usd'));
        $merchantReference = 'card-'.$enrollment->getKey().'-'.Str::lower(Str::random(10));

        $transaction = PaymentTransaction::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'course_id' => $course->getKey(),
            'student_id' => $enrollment->student_id,
            'instructor_id' => $instructor->getKey(),
            'merchant_reference' => $merchantReference,
            'amount_cents' => $amount,
            'fee_cents' => $fee,
            'net_cents' => $amount - $fee,
            'currency' => $course->currency?->value ?? 'USD',
            'status' => TransactionStatus::Pending,
        ]);

        $return = route('student.payment.show', ['course' => $course->getKey()]);

        try {
            $response = Http::withToken((string) config('payments.stripe.secret'))
                ->asForm()
                ->post($this->url('/v1/checkout/sessions'), [
                    'mode' => 'payment',
                    'line_items[0][price_data][currency]' => $currency,
                    'line_items[0][price_data][product_data][name]' => $course->title,
                    'line_items[0][price_data][unit_amount]' => $amount,
                    'line_items[0][quantity]' => 1,
                    'success_url' => $return.'?payment=success&session_id={CHECKOUT_SESSION_ID}',
                    'cancel_url' => $return.'?payment=cancelled',
                    'client_reference_id' => (string) $enrollment->getKey(),
                    'customer_email' => $enrollment->student?->email,
                    'metadata[enrollment_id]' => (string) $enrollment->getKey(),
                    'metadata[course_id]' => (string) $course->getKey(),
                    'metadata[instructor_id]' => (string) $instructor->getKey(),
                    'metadata[merchant_reference]' => $merchantReference,
                ]);

            $this->assertOk($response, 'start a card payment');

            /** @var array<string, mixed> $data */
            $data = $response->json();
        } catch (Throwable $exception) {
            report($exception);

            $transaction->forceFill([
                'status' => TransactionStatus::Failed,
                'payload' => ['error' => 'The payment provider returned an error.'],
            ])->save();

            throw $exception;
        }

        $url = (string) ($data['url'] ?? '');

        if ($url === '') {
            $transaction->forceFill([
                'status' => TransactionStatus::Failed,
                'payload' => $data,
            ])->save();

            throw new RuntimeException('Stripe did not return a checkout URL.');
        }

        $transaction->forceFill([
            'reference' => (string) ($data['id'] ?? ''),
            'payload' => $data,
        ])->save();

        return $url;
    }

    /** Verifies a Stripe webhook request and applies it. Completed checkout sessions mark the payment and enrollment as paid in the database. Expired or failed checkout sessions mark the pending transaction as failed. Throws an exception if the webhook signature or payload is invalid. */
    public function webhook(Request $request): void
    {
        $this->assertConfigured();

        $payload = $this->verifiedPayload($request);
        $type = (string) ($payload['type'] ?? '');
        $object = (array) data_get($payload, 'data.object', []);

        match ($type) {
            'checkout.session.completed' => $this->completeCheckout($object),
            'checkout.session.expired', 'checkout.session.async_payment_failed' => $this->failCheckout($object),
            default => null,
        };
    }

    /** Confirms a checkout session directly with Stripe over HTTP if the browser returned before the webhook arrived. If Stripe reports the session as paid, completes the payment in the database. */
    public function confirmCheckout(string $sessionId): void
    {
        $this->assertConfigured();

        if (! preg_match('/^cs_[A-Za-z0-9_-]+$/', $sessionId)) {
            return;
        }

        $response = Http::withToken((string) config('payments.stripe.secret'))
            ->get($this->url('/v1/checkout/sessions/'.rawurlencode($sessionId)));

        $this->assertOk($response, 'confirm the card payment');

        /** @var array<string, mixed>|null $session */
        $session = $response->json();

        if (is_array($session) && ($session['payment_status'] ?? null) === 'paid') {
            $this->completeCheckout($session);
        }
    }

    /** Sends an amount to the instructor connected Stripe account over HTTP as a transfer. Returns the Stripe transfer reference. Throws an exception if the instructor has no connected account or Stripe returns an error or no reference. */
    public function transfer(User $instructor, int $amountCents, string $currency): string
    {
        $this->assertConfigured();

        $account = (string) ($instructor->stripe_account_id ?? '');

        if ($account === '') {
            throw new RuntimeException('Connect a payout account before withdrawing.');
        }

        $response = Http::withToken((string) config('payments.stripe.secret'))
            ->asForm()
            ->post($this->url('/v1/transfers'), [
                'amount' => $amountCents,
                'currency' => Str::lower($currency),
                'destination' => $account,
                'metadata[instructor_id]' => (string) $instructor->getKey(),
            ]);

        $this->assertOk($response, 'send the withdrawal');

        $reference = (string) ($response->json('id') ?? '');

        if ($reference === '') {
            throw new RuntimeException('Stripe did not return a transfer reference.');
        }

        return $reference;
    }

    /** Creates a Stripe Express account for the instructor if needed, then creates an onboarding link over HTTP and returns its URL. Saving a new account id writes to the database. */
    public function onboardingUrl(User $instructor): string
    {
        $this->assertConfigured();

        $account = $this->createAccount($instructor);

        $response = Http::withToken((string) config('payments.stripe.secret'))
            ->asJson()
            ->post($this->url('/v2/core/account_links'), [
                'account' => $account,
                'use_case' => [
                    'type' => 'account_onboarding',
                    'account_onboarding' => [
                        'collection_options' => ['fields' => 'eventually_due'],
                        'refresh_url' => route('instructor.payouts'),
                        'return_url' => route('instructor.payouts').'?stripe=returned',
                    ],
                ],
            ]);

        $this->assertOk($response, 'create an onboarding link');

        $url = (string) ($response->json('url') ?? '');

        if ($url === '') {
            throw new RuntimeException('Stripe did not return an onboarding URL.');
        }

        return $url;
    }

    /** Refreshes the instructor Stripe capability flags from Stripe over HTTP after onboarding. Saves the flags to the database. Does nothing if the instructor has no connected account. */
    public function syncAccount(User $instructor): void
    {
        $this->assertConfigured();

        $account = (string) ($instructor->stripe_account_id ?? '');

        if ($account === '') {
            return;
        }

        $response = Http::withToken((string) config('payments.stripe.secret'))
            ->get($this->url('/v2/core/accounts/'.rawurlencode($account)), [
                'include' => ['configuration.merchant', 'configuration.recipient'],
            ]);

        $this->assertOk($response, 'refresh the payout account');

        /** @var array<string, mixed> $data */
        $data = $response->json();

        $instructor->forceFill([
            'stripe_charges_enabled' => data_get($data, 'configuration.merchant.capabilities.card_payments.status') === 'active',
            'stripe_payouts_enabled' => data_get($data, 'configuration.recipient.capabilities.stripe_balance.stripe_transfers.status') === 'active'
                || data_get($data, 'configuration.merchant.capabilities.stripe_balance.payouts.status') === 'active',
        ])->save();
    }

    /** Marks a payment transaction as succeeded from a completed Stripe checkout session. Runs in a database transaction. Marks the enrollment as paid and deposits the instructor net amount into the instructor wallet. Does nothing if the transaction is missing, has no merchant reference, or is already succeeded. */
    private function completeCheckout(array $session): void
    {
        $merchantReference = (string) data_get($session, 'metadata.merchant_reference', '');

        if ($merchantReference === '') {
            return;
        }

        $transaction = PaymentTransaction::query()
            ->where('merchant_reference', $merchantReference)
            ->first();

        if ($transaction === null || $transaction->status === TransactionStatus::Succeeded) {
            return;
        }

        DB::transaction(function () use ($transaction, $session): void {
            /** @var PaymentTransaction $locked */
            $locked = PaymentTransaction::query()->lockForUpdate()->findOrFail($transaction->getKey());

            if ($locked->status === TransactionStatus::Succeeded) {
                return;
            }

            $locked->forceFill([
                'reference' => (string) ($session['id'] ?? $locked->reference),
                'amount_cents' => (int) ($session['amount_total'] ?? $locked->amount_cents),
                'status' => TransactionStatus::Succeeded,
                'payload' => $session,
            ])->save();

            $enrollment = $locked->enrollment;

            if ($enrollment === null) {
                return;
            }

            $enrollment->forceFill([
                'payment_status' => PaymentStatus::Paid,
                'amount_paid_cents' => (int) $locked->amount_cents,
                'paid_at' => $enrollment->paid_at ?? now(),
                'payment_reference' => (string) ($session['payment_intent'] ?? $session['id'] ?? $locked->reference),
            ])->save();

            $instructor = $locked->instructor;

            if ($instructor !== null && (int) $locked->net_cents > 0) {
                $instructor->deposit((int) $locked->net_cents, [
                    'description' => 'Card sale '.$locked->merchant_reference,
                    'payment_transaction_id' => (int) $locked->getKey(),
                ]);
            }
        });
    }

    /** Marks a pending payment transaction as failed from an expired or failed Stripe checkout session. This method updates the database. */
    private function failCheckout(array $session): void
    {
        $merchantReference = (string) data_get($session, 'metadata.merchant_reference', '');

        if ($merchantReference === '') {
            return;
        }

        PaymentTransaction::query()
            ->where('merchant_reference', $merchantReference)
            ->where('status', TransactionStatus::Pending->value)
            ->update([
                'status' => TransactionStatus::Failed->value,
                'payload' => ['session' => $session],
            ]);
    }

    /** Returns the instructor Stripe account id. If none is stored, creates a Stripe Express account over HTTP, saves the account id to the database, and returns it. */
    private function createAccount(User $instructor): string
    {
        if (filled($instructor->stripe_account_id)) {
            return (string) $instructor->stripe_account_id;
        }

        $response = Http::withToken((string) config('payments.stripe.secret'))
            ->asJson()
            ->post($this->url('/v2/core/accounts'), [
                'contact_email' => $instructor->email,
                'display_name' => $instructor->name,
                'dashboard' => 'full',
                'identity' => [
                    'country' => Str::upper((string) config('payments.stripe.country', 'US')),
                ],
                'defaults' => [
                    'responsibilities' => [
                        'fees_collector' => 'stripe',
                        'losses_collector' => 'stripe',
                    ],
                ],
                'configuration' => [
                    'merchant' => [
                        'capabilities' => [
                            'card_payments' => ['requested' => true],
                        ],
                    ],
                    'recipient' => [
                        'capabilities' => [
                            'stripe_balance' => [
                                'stripe_transfers' => ['requested' => true],
                            ],
                        ],
                    ],
                ],
                'include' => ['configuration.merchant', 'configuration.recipient', 'defaults'],
                'metadata' => [
                    'user_id' => (string) $instructor->getKey(),
                ],
            ]);

        $this->assertOk($response, 'create a payout account');

        $account = (string) ($response->json('id') ?? '');

        if ($account === '') {
            throw new RuntimeException('Stripe did not return a connected account.');
        }

        $instructor->forceFill(['stripe_account_id' => $account])->save();

        return $account;
    }

    /**
     * Verifies the Stripe webhook signature and returns the decoded payload. Throws an exception if the secret is missing, the signature is invalid, or the payload is not an array.
     *
     * @return array<string, mixed>
     */
    private function verifiedPayload(Request $request): array
    {
        $secret = (string) config('payments.stripe.webhook_secret');
        $body = $request->getContent();
        $header = (string) $request->header('Stripe-Signature', '');

        if ($secret === '' || ! $this->validSignature($header, $body, $secret)) {
            throw new RuntimeException('Invalid Stripe webhook signature.');
        }

        /** @var array<string, mixed>|null $payload */
        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            throw new RuntimeException('Invalid Stripe webhook payload.');
        }

        return $payload;
    }

    /** Returns whether a Stripe webhook signature header is valid for the request body and secret, and is within five minutes of the current time. */
    private function validSignature(string $header, string $body, string $secret): bool
    {
        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = (string) ($parts['t'] ?? '');
        $provided = (string) ($parts['v1'] ?? '');

        if ($timestamp === '' || $provided === '' || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        return hash_equals(
            hash_hmac('sha256', $timestamp.'.'.$body, $secret),
            $provided,
        );
    }

    /** Returns the platform fee for an amount, using the configured fee percentage. */
    private function fee(int $amountCents): int
    {
        $percent = max(0.0, min(100.0, (float) config('payments.platform_fee_percent', 5)));

        return (int) round($amountCents * $percent / 100);
    }

    /** Throws an exception if card payments are not configured. */
    private function assertConfigured(): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('Card payments are not set up on this platform yet.');
        }
    }

    /** Throws an exception with the Stripe error message if an HTTP response is not successful. The action text is included in the exception message. */
    private function assertOk(Response $response, string $action): void
    {
        if ($response->successful()) {
            return;
        }

        $message = (string) data_get($response->json(), 'error.message', $response->body());

        throw new RuntimeException('Could not '.$action.': '.$message);
    }

    /** Returns the full Stripe API URL for a path. */
    private function url(string $path): string
    {
        return rtrim((string) config('payments.stripe.base_url', 'https://api.stripe.com'), '/').$path;
    }
}
