import { Head, router, useForm } from '@inertiajs/react';
import { Bank, CheckCircle, LockKey, Receipt, Wallet } from '@phosphor-icons/react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import Stat from '@/components/ui/Stat';
import { routes } from '@/lib/routes';
import { pluralize } from '@/lib/utils';
import type { PaymentTransactionRow, PayoutRow } from '@/types';

interface PayoutsProps {
    stripe: {
        configured: boolean;
        connected: boolean;
        charges_enabled: boolean;
        payouts_enabled: boolean;
    };
    totals: {
        gross_cents: number;
        fees_cents: number;
        net_cents: number;
        available_cents: number;
        currency: string;
    };
    transactions: PaymentTransactionRow[];
    payouts: PayoutRow[];
}

function money(cents: number, currency: string): string {
    try {
        return new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency,
        }).format(cents / 100);
    } catch {
        return `${currency} ${(cents / 100).toFixed(2)}`;
    }
}

function statusTone(status: string): string {
    if (status === 'succeeded' || status === 'paid') {
        return 'chip chip-brand';
    }

    if (status === 'failed' || status === 'canceled') {
        return 'chip chip-danger';
    }

    return 'chip chip-warn';
}

export default function InstructorPayouts({ stripe, totals, transactions, payouts }: PayoutsProps) {
    const form = useForm({ amount: '' });
    const currency = totals.currency;
    const canWithdraw = stripe.configured && stripe.connected && stripe.payouts_enabled && totals.available_cents > 0;

    function connect(): void {
        router.post(routes.instructor.payoutsOnboarding, {}, { preserveScroll: true });
    }

    function withdraw(event: FormEvent): void {
        event.preventDefault();

        if (!canWithdraw) {
            return;
        }

        form.post(routes.instructor.payoutsWithdraw, {
            preserveScroll: true,
            onSuccess: () => form.reset('amount'),
        });
    }

    function fillAvailable(): void {
        form.setData('amount', (totals.available_cents / 100).toFixed(2));
    }

    return (
        <>
            <Head title="Payouts" />

            <header>
                <h1 className="page-title">Payouts</h1>
                <p className="page-sub">
                    Students pay Cognita for their courses. Your share is held here until you withdraw it to your
                    connected Stripe account.
                </p>
            </header>

            {!stripe.configured ? (
                <section className="card border-warn/30 bg-warn-soft/40 p-4">
                    <p className="text-[13.5px] font-medium text-ink">Stripe is not configured</p>
                    <p className="meta mt-1">
                        Add <code className="text-[12px]">STRIPE_SECRET_KEY</code> to the environment to collect card
                        payments and send instructor withdrawals.
                    </p>
                </section>
            ) : null}

            {stripe.configured && !stripe.connected ? (
                <section className="card border-brand/30 bg-brand-soft/25 p-4">
                    <div className="flex items-start gap-3">
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand">
                            <Wallet size={18} aria-hidden="true" />
                        </span>
                        <div className="min-w-0">
                            <h2 className="section-title">Connect a payout account</h2>
                            <p className="mt-1 text-[13px] leading-relaxed text-ink-muted">
                                Students can pay now. Connect Stripe so Cognita has somewhere to send your earnings
                                when you withdraw. Stripe collects the bank details; Cognita never stores them.
                            </p>
                            <Button className="mt-3" size="sm" onClick={connect}>
                                <Bank size={15} aria-hidden="true" />
                                Set up payouts
                            </Button>
                        </div>
                    </div>
                </section>
            ) : null}

            {stripe.connected ? (
                <section className="card flex flex-wrap items-center gap-3 p-4">
                    <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand/10 text-brand">
                        {stripe.payouts_enabled ? (
                            <CheckCircle size={18} weight="fill" aria-hidden="true" />
                        ) : (
                            <LockKey size={18} aria-hidden="true" />
                        )}
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="text-[13.5px] font-medium text-ink">
                            {stripe.payouts_enabled ? 'Your payout account is ready' : 'Stripe needs a little more information'}
                        </p>
                        <p className="meta mt-0.5">
                            {stripe.payouts_enabled
                                ? 'You can withdraw your available balance at any time.'
                                : 'Finish onboarding with Stripe, then return here to refresh your status.'}
                        </p>
                    </div>
                    {!stripe.payouts_enabled ? (
                        <Button size="sm" variant="outline" onClick={connect}>
                            Continue setup
                        </Button>
                    ) : null}
                </section>
            ) : null}

            <section className="kpi-row grid-cols-2 xl:grid-cols-4" aria-label="Earnings">
                <Stat
                    label="Collected by card"
                    value={money(totals.gross_cents, currency)}
                    hint={pluralize(transactions.length, 'payment') + ' shown below'}
                    icon={Receipt}
                />
                <Stat
                    label="Platform fee"
                    value={money(totals.fees_cents, currency)}
                    hint="Kept by Cognita"
                />
                <Stat
                    label="Your earnings"
                    value={money(totals.net_cents, currency)}
                    hint="Total from paid classes"
                />
                <Stat
                    label="Available to withdraw"
                    value={money(totals.available_cents, currency)}
                    hint="Not yet sent to you"
                    icon={Wallet}
                    tone={totals.available_cents > 0 ? 'live' : 'neutral'}
                />
            </section>

            <section className="card" aria-labelledby="withdraw-heading">
                <div className="card-head">
                    <div>
                        <h2 id="withdraw-heading" className="section-title">
                            Withdraw earnings
                        </h2>
                        <p className="meta mt-0.5">
                            Stripe sends the money to your connected account, then pays your bank on its normal schedule.
                        </p>
                    </div>
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand">
                        <Bank size={18} aria-hidden="true" />
                    </span>
                </div>

                {totals.available_cents <= 0 ? (
                    <p className="px-4 py-4 text-[13px] text-ink-muted">
                        There is nothing to withdraw yet. Available balance appears here after a student's card payment
                        is confirmed.
                    </p>
                ) : (
                    <form onSubmit={withdraw} className="flex flex-col gap-3 border-t border-line p-4 sm:flex-row sm:items-end">
                        <label className="sm:w-[220px]">
                            <span className="label">Amount ({currency})</span>
                            <input
                                className="input"
                                type="number"
                                min="0.01"
                                max={(totals.available_cents / 100).toFixed(2)}
                                step="0.01"
                                value={form.data.amount}
                                onChange={(event) => form.setData('amount', event.target.value)}
                                placeholder={(totals.available_cents / 100).toFixed(2)}
                                disabled={!canWithdraw || form.processing}
                            />
                        </label>

                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" variant="primary" disabled={!canWithdraw || form.processing}>
                                {form.processing ? 'Sending' : 'Withdraw'}
                            </Button>
                            <Button type="button" variant="outline" onClick={fillAvailable} disabled={!canWithdraw}>
                                Use full balance
                            </Button>
                        </div>

                        <p className="meta sm:ml-auto">Available: {money(totals.available_cents, currency)}</p>

                        {form.errors.amount ? (
                            <p className="error" role="alert">
                                {form.errors.amount}
                            </p>
                        ) : null}
                    </form>
                )}
            </section>

            <div className="grid items-start gap-6 lg:grid-cols-2">
                <section className="card">
                    <div className="card-head">
                        <div>
                            <h2 className="section-title">Card payments</h2>
                            <p className="meta mt-0.5">The most recent sales that used Stripe Checkout.</p>
                        </div>
                    </div>

                    {transactions.length === 0 ? (
                        <EmptyState
                            title="No card payments yet"
                            body="When a student pays for one of your paid classes with a card, the sale appears here."
                        />
                    ) : (
                        <ul className="divide-y divide-line">
                            {transactions.map((transaction) => (
                                <li key={transaction.id} className="flex items-start gap-3 px-4 py-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-[13.5px] font-medium text-ink">
                                            {transaction.student}
                                        </p>
                                        <p className="meta mt-0.5 truncate">
                                            {transaction.classroom ?? 'Class removed'} · {transaction.created_at}
                                        </p>
                                    </div>
                                    <div className="shrink-0 text-right">
                                        <p className="text-[13.5px] font-semibold text-ink">
                                            {money(transaction.net_cents, transaction.currency)}
                                        </p>
                                        <span className={`${statusTone(transaction.status)} mt-1`}>
                                            {transaction.status_label}
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="card">
                    <div className="card-head">
                        <div>
                            <h2 className="section-title">Withdrawal history</h2>
                            <p className="meta mt-0.5">Transfers from Cognita to your connected account.</p>
                        </div>
                    </div>

                    {payouts.length === 0 ? (
                        <EmptyState
                            title="No withdrawals yet"
                            body="Once your balance is positive, withdraw it here and the transfer will appear in this list."
                        />
                    ) : (
                        <ul className="divide-y divide-line">
                            {payouts.map((payout) => (
                                <li key={payout.id} className="flex items-start gap-3 px-4 py-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-[13.5px] font-medium text-ink">
                                            {money(payout.amount_cents, payout.currency)}
                                        </p>
                                        <p className="meta mt-0.5 truncate">
                                            {payout.created_at}
                                            {payout.reference ? ` · ${payout.reference}` : ''}
                                        </p>
                                    </div>
                                    <span className={`${statusTone(payout.status)} shrink-0`}>
                                        {payout.status_label}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
