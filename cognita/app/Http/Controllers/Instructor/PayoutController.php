<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\PayoutStatus;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentTransactionResource;
use App\Http\Resources\PayoutResource;
use App\Models\PaymentTransaction;
use App\Models\Payout;
use App\Models\User;
use App\Services\StripePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * An instructor's earnings and withdrawals.
 *
 * Students pay Cognita. The platform keeps its fee and holds the instructor's
 * share until they withdraw it to their connected Stripe account.
 */
class PayoutController extends Controller
{
    public function index(Request $request, StripePayments $stripe): Response
    {
        $this->authorize('viewInstructorDashboard', User::class);

        /** @var User $instructor */
        $instructor = $request->user();

        if ($request->query('stripe') === 'returned') {
            try {
                $stripe->syncAccount($instructor);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $transactions = PaymentTransaction::query()
            ->where('instructor_id', $instructor->getKey())
            ->with(['student:id,name', 'course:id,title'])
            ->latest()
            ->limit(25)
            ->get();

        $succeeded = PaymentTransaction::query()
            ->where('instructor_id', $instructor->getKey())
            ->where('status', TransactionStatus::Succeeded->value);

        $payouts = Payout::query()
            ->where('instructor_id', $instructor->getKey())
            ->latest()
            ->get();

        $earnings = (int) (clone $succeeded)->sum('net_cents');
        $available = (int) $instructor->balanceInt;

        return Inertia::render('Instructor/Payouts', [
            'stripe' => [
                'configured' => $stripe->configured(),
                'connected' => filled($instructor->stripe_account_id),
                'charges_enabled' => (bool) $instructor->stripe_charges_enabled,
                'payouts_enabled' => (bool) $instructor->stripe_payouts_enabled,
            ],
            'totals' => [
                'gross_cents' => (int) (clone $succeeded)->sum('amount_cents'),
                'fees_cents' => (int) (clone $succeeded)->sum('fee_cents'),
                'net_cents' => $earnings,
                'available_cents' => max(0, $available),
                'currency' => $transactions->first()?->currency ?? 'USD',
            ],
            'transactions' => PaymentTransactionResource::collection($transactions)->resolve(),
            'payouts' => PayoutResource::collection($payouts->take(25)->values())->resolve(),
        ]);
    }

    public function withdraw(Request $request, StripePayments $stripe): RedirectResponse
    {
        $this->authorize('viewInstructorDashboard', User::class);

        /** @var User $instructor */
        $instructor = $request->user();

        /** @var array{amount: numeric-string|float|int} $data */
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $amountCents = (int) round((float) $data['amount'] * 100);

        $currency = (string) (PaymentTransaction::query()
            ->where('instructor_id', $instructor->getKey())
            ->where('status', TransactionStatus::Succeeded->value)
            ->value('currency') ?? 'USD');

        $available = (int) $instructor->balanceInt;

        if ($amountCents > $available) {
            return back()->withErrors(['amount' => 'That is more than your available balance.'])->withInput();
        }

        try {
            $reference = $stripe->transfer($instructor, $amountCents, $currency);

            try {
                $instructor->withdraw($amountCents, [
                    'description' => 'Withdrawal '.$reference,
                    'payout_reference' => $reference,
                ]);
            } catch (Throwable $exception) {
                $instructor->deposit($amountCents, [
                    'description' => 'Refund for failed withdrawal '.$reference,
                ]);

                throw $exception;
            }
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $exception->getMessage());
        }

        Payout::query()->create([
            'instructor_id' => $instructor->getKey(),
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'status' => PayoutStatus::Paid,
            'reference' => $reference,
            'paid_at' => now(),
        ]);

        return to_route('instructor.payouts')->with('success', 'Your withdrawal is on its way to your Stripe account.');
    }

    public function onboarding(Request $request, StripePayments $stripe): RedirectResponse
    {
        $this->authorize('viewInstructorDashboard', User::class);

        /** @var User $instructor */
        $instructor = $request->user();

        try {
            return redirect()->away($stripe->onboardingUrl($instructor));
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $exception->getMessage());
        }
    }
}
