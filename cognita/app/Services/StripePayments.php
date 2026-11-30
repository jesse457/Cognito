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
 * Card payments and instructor withdrawals through Stripe.
 *
 * Checkout collects every sale on the Cognita Stripe account. The platform
 * keeps its fee and records the instructor's share; a withdrawal later sends
 * that share to the instructor's connected Stripe account with a Transfer.
 */
class StripePayments
{
    public function configured(): bool
    {
        return filled(config('payments.stripe.secret'));
    }

    /** Open a Checkout Session and return the URL the student should visit. */
    public function start(Enrollment $enrollment): string
    {
        $this->assertConfigured();

        $enrollment->loadMissing(['classroom.course', 'classroom.instructor', 'student']);

        $classroom = $enrollment->classroom;
        $course = $classroom->course;
        $instructor = $classroom->instructor ?? $course?->instructor;

        if ($course === null || $instructor === null) {
            throw new RuntimeException('This class is not attached to an instructor who can receive payments.');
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
            'classroom_id' => $classroom->getKey(),
            'student_id' => $enrollment->student_id,
            'instructor_id' => $instructor->getKey(),
            'merchant_reference' => $merchantReference,
            'amount_cents' => $amount,
            'fee_cents' => $fee,
            'net_cents' => $amount - $fee,
            'currency' => $course->currency?->value ?? 'USD',
            'status' => TransactionStatus::Pending,
        ]);

        $return = route('student.payment.show', ['classroom' => $classroom->getKey()]);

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
                    'metadata[classroom_id]' => (string) $classroom->getKey(),
                    'metadata[instructor_id]' => (string) $instructor->getKey(),
                    'metadata[merchant_reference]' => $merchantReference,
                ]);

            $this->assertOk($response, 'start a card payment');

            /** @var array<string, mixed> $data */
            $data = $response->json();
        } catch (Throwable $exception) {
            $transaction->forceFill([
                'status' => TransactionStatus::Failed,
                'payload' => ['error' => $exception->getMessage()],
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

    /** Verify and apply a Stripe webhook. */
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

    /** Fallback for browsers that return before the signed webhook arrives. */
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

    /** Send an instructor's share to their connected Stripe account. */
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

    /** Create the Express account if needed, then return its onboarding URL. */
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

    /** Refresh the cached capability flags after an onboarding round trip. */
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

    /** @return array<string, mixed> */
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

    private function fee(int $amountCents): int
    {
        $percent = max(0.0, min(100.0, (float) config('payments.platform_fee_percent', 5)));

        return (int) round($amountCents * $percent / 100);
    }

    private function assertConfigured(): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('Card payments are not set up on this platform yet.');
        }
    }

    private function assertOk(Response $response, string $action): void
    {
        if ($response->successful()) {
            return;
        }

        $message = (string) data_get($response->json(), 'error.message', $response->body());

        throw new RuntimeException('Could not '.$action.': '.$message);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('payments.stripe.base_url', 'https://api.stripe.com'), '/').$path;
    }
}
