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
 * Shows an instructor earnings and payout history and handles withdrawals
 * to a connected Stripe account. Student payments are held by the
 * platform. The instructor share is available for withdrawal.
 */
class PayoutController extends Controller
{
    /**
     * Shows the instructor earnings, available balance, payout history, and
     * Stripe account status.
     *
     * When the request has `stripe` set to `returned`, the Stripe account
     * details are synced before the page is shown. No other database records
     * are written.
     *
     * @param  Request  $request  Current request, with an optional `stripe` return flag.
     * @param  StripePayments  $stripe  Stripe service used to sync the connected account.
     * @return Response Inertia response rendering `Instructor/Payouts` with payload keys `stripe`, `totals`, `transactions`, and `payouts`. `transactions` and `payouts` are paginators using independent page query names.
     */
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
            ->paginate(25, ['*'], 'transactions_page')
            ->withQueryString()
            ->through(static fn (PaymentTransaction $transaction): array => (new PaymentTransactionResource($transaction))->resolve());

        $totals = PaymentTransaction::query()
            ->where('instructor_id', $instructor->getKey())
            ->where('status', TransactionStatus::Succeeded->value)
            ->selectRaw('COALESCE(SUM(amount_cents), 0) as gross_cents, COALESCE(SUM(fee_cents), 0) as fees_cents, COALESCE(SUM(net_cents), 0) as net_cents')
            ->first();

        $payouts = Payout::query()
            ->where('instructor_id', $instructor->getKey())
            ->latest()
            ->paginate(25, ['*'], 'payouts_page')
            ->withQueryString()
            ->through(static fn (Payout $payout): array => (new PayoutResource($payout))->resolve());

        $currency = (string) (PaymentTransaction::query()
            ->where('instructor_id', $instructor->getKey())
            ->latest()
            ->value('currency') ?? 'USD');

        $available = (int) $instructor->balanceInt;

        return Inertia::render('Instructor/Payouts', [
            'stripe' => [
                'configured' => $stripe->configured(),
                'connected' => filled($instructor->stripe_account_id),
                'charges_enabled' => (bool) $instructor->stripe_charges_enabled,
                'payouts_enabled' => (bool) $instructor->stripe_payouts_enabled,
            ],
            'totals' => [
                'gross_cents' => (int) ($totals?->gross_cents ?? 0),
                'fees_cents' => (int) ($totals?->fees_cents ?? 0),
                'net_cents' => (int) ($totals?->net_cents ?? 0),
                'available_cents' => max(0, $available),
                'currency' => $currency,
            ],
            'transactions' => $transactions,
            'payouts' => $payouts,
        ]);
    }

    /**
     * Withdraws the submitted amount to the instructor connected Stripe
     * account and redirects to the payouts page with a success flash message.
     *
     * Creates a Stripe transfer, writes the withdrawal in the wallet records,
     * and creates a payout record. Returns a validation error on `amount` when
     * the amount exceeds the available balance. Returns an error flash message
     * when the transfer fails.
     *
     * @param  Request  $request  Validated withdrawal amount.
     * @param  StripePayments  $stripe  Stripe service used to send the transfer.
     * @return RedirectResponse Redirects to the payouts route with a `success` flash message, or back with an `error` flash message.
     */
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
            return back()->withErrors(['amount' => 'The amount is more than your available balance.'])->withInput();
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

            return back()->with('error', 'Something went wrong while setting up the payout. Please try again. If the problem continues, please contact support.');
        }

        Payout::query()->create([
            'instructor_id' => $instructor->getKey(),
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'status' => PayoutStatus::Paid,
            'reference' => $reference,
            'paid_at' => now(),
        ]);

        return to_route('instructor.payouts')->with('success', 'Your withdrawal has been sent to your Stripe account.');
    }

    /**
     * Redirects the instructor to Stripe to connect or update their payout
     * account.
     *
     * Creates or resumes the Stripe onboarding session through the Stripe
     * service. Returns an error flash message when the onboarding URL cannot
     * be created.
     *
     * @param  Request  $request  Current request.
     * @param  StripePayments  $stripe  Stripe service that creates the onboarding URL.
     * @return RedirectResponse Redirects away to Stripe, or back with an `error` flash message.
     */
    public function onboarding(Request $request, StripePayments $stripe): RedirectResponse
    {
        $this->authorize('viewInstructorDashboard', User::class);

        /** @var User $instructor */
        $instructor = $request->user();

        try {
            return redirect()->away($stripe->onboardingUrl($instructor));
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Something went wrong while setting up the payout. Please try again. If the problem continues, please contact support.');
        }
    }
}
