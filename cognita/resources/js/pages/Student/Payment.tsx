import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Bank,
    CheckCircle,
    CircleNotch,
    CreditCard,
    LockKey,
    Receipt,
    ShieldCheck,
} from '@phosphor-icons/react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import { csrfToken } from '@/lib/http';
import { routes } from '@/lib/routes';
import type { PaymentState } from '@/types';

/**
 * Props for the student payment page.
 *
 * @property course - The course the student is paying for.
 * @property payment - Payment state, price, and payment methods for the course.
 * @property checkout_result - The card checkout result, or null if no checkout was attempted.
 */
interface PaymentPageProps {
    course: {
        id: number;
        title: string;
        instructor: string | null;
    };
    payment: PaymentState;
    checkout_result: 'success' | 'cancelled' | null;
}

/**
 * The student payment page for one course.
 *
 * This page offers card payment first. It then shows any payment link or
 * instructions added by the instructor. It also contains a form for the
 * student to report a payment made by another method.
 *
 * @param props.course - The course the student is paying for.
 * @param props.payment - Payment state, price, and payment methods for the course.
 * @param props.checkout_result - The card checkout result, or null.
 * @returns The payment page.
 */
export default function StudentPayment({ course, payment, checkout_result: checkoutResult }: PaymentPageProps) {
    const form = useForm({ payment_reference: payment.reference ?? '' });
    const label = payment.price_label ?? 'this course';

    function submitManual(event: FormEvent): void {
        event.preventDefault();

        if (payment.course_id === null) {
            return;
        }

        form.post(routes.student.coursePaymentSubmit(payment.course_id), { preserveScroll: true });
    }

    return (
        <>
            <Head title={`Pay for ${course.title}`} />

            <nav className="flex items-center gap-1.5 text-xs text-ink-muted" aria-label="Breadcrumb">
                <Link href={routes.student.courses} className="inline-flex items-center gap-1 hover:text-ink">
                    <ArrowLeft size={13} aria-hidden="true" />
                    Courses
                </Link>
                <span aria-hidden="true">/</span>
                <Link href={routes.student.course(course.id)} className="hover:text-ink">{course.title}</Link>
                <span aria-hidden="true">/</span>
                <span className="text-ink">Payment</span>
            </nav>

            <header className="flex flex-wrap items-end justify-between gap-4">
                <div className="min-w-0">
                    <p className="eyebrow">Secure checkout</p>
                    <h1 className="page-title mt-1.5">Pay for {course.title}</h1>
                    <p className="page-sub mt-2 max-w-[70ch]">
                        Your place in the course is reserved. Choose how you want to pay; the lessons unlock once your payment is confirmed.
                    </p>
                </div>
                <span
                    className={
                        payment.status === 'pending' ? 'chip chip-brand' : 'chip chip-neutral'
                    }
                >
                    {payment.status_label}
                </span>
            </header>

            {checkoutResult === 'success' ? (
                <div className="rounded-xl border border-brand/30 bg-brand-soft/40 p-4 text-[13px] text-ink-muted">
                    <p className="flex items-center gap-2 font-medium text-ink">
                        <CircleNotch size={15} className="animate-spin" aria-hidden="true" />
                        Confirming your card payment
                    </p>
                    <p className="mt-1.5 max-w-[72ch]">
                        Stripe accepted the checkout. This page updates as soon as the payment confirmation arrives.
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="mt-3"
                        onClick={() => router.reload()}
                    >
                        Check again
                    </Button>
                </div>
            ) : null}

            {checkoutResult === 'cancelled' ? (
                <div className="rounded-xl border border-warn/30 bg-warn-soft/50 p-4 text-[13px] text-ink-muted">
                    <p className="font-medium text-ink">Checkout was cancelled</p>
                    <p className="mt-1.5">Nothing was charged. You can pay by card below or use another method.</p>
                </div>
            ) : null}

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="flex flex-col gap-5">
                    <section className="card overflow-hidden" aria-labelledby="pay-card-heading">
                        <div className="card-head">
                            <div>
                                <h2 id="pay-card-heading" className="section-title">
                                    Pay by card
                                </h2>
                                <p className="meta mt-0.5">
                                    Secure Checkout by Stripe. Cognita collects the payment. Your card details never
                                    reach our servers.
                                </p>
                            </div>
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand">
                                <CreditCard size={18} aria-hidden="true" />
                            </span>
                        </div>

                        <div className="flex flex-col gap-3 border-t border-line p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p className="text-[14px] font-semibold text-ink">{label}</p>
                                <p className="meta mt-0.5">One-time payment · collected by Cognita</p>
                            </div>

                            {payment.can_checkout && payment.course_id !== null ? (
                                <form method="post" action={routes.student.courseCheckout(payment.course_id)}>
                                    <input type="hidden" name="_token" value={csrfToken()} />
                                    <button type="submit" className="btn btn-primary">
                                        <CreditCard size={16} aria-hidden="true" />
                                        Pay {label} by card
                                        <ArrowRight size={14} weight="bold" aria-hidden="true" />
                                    </button>
                                </form>
                            ) : (
                                <p className="max-w-[40ch] text-[12.5px] leading-relaxed text-ink-muted">
                                    Card checkout is not available for this payment. Use the payment link or the
                                    instructions below instead.
                                </p>
                            )}
                        </div>
                    </section>

                    {payment.payment_url || payment.payment_instructions ? (
                        <section className="card overflow-hidden" aria-labelledby="other-ways-heading">
                            <div className="card-head">
                                <div>
                                    <h2 id="other-ways-heading" className="section-title">
                                        Other ways to pay
                                    </h2>
                                    <p className="meta mt-0.5">Set by your instructor for this course.</p>
                                </div>
                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-surface-sunken text-ink-muted">
                                    <Bank size={18} aria-hidden="true" />
                                </span>
                            </div>

                            {payment.payment_url ? (
                                <div className="flex flex-col gap-2 border-t border-line px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                                    <p className="text-[13px] text-ink-muted">
                                        Open the instructor's payment page in a new tab.
                                    </p>
                                    <a
                                        href={payment.payment_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="btn btn-outline btn-sm shrink-0"
                                    >
                                        Open payment link
                                        <ArrowRight size={14} aria-hidden="true" />
                                    </a>
                                </div>
                            ) : null}

                            {payment.payment_instructions ? (
                                <div className="border-t border-line px-4 py-3.5">
                                    <p className="label">Payment instructions</p>
                                    <p className="mt-1.5 max-w-[72ch] whitespace-pre-line text-[12.5px] leading-relaxed text-ink-muted">
                                        {payment.payment_instructions}
                                    </p>
                                </div>
                            ) : null}
                        </section>
                    ) : null}

                    <section className="card overflow-hidden" aria-labelledby="manual-heading">
                        <div className="card-head">
                            <div>
                                <h2 id="manual-heading" className="section-title">
                                    Already paid another way?
                                </h2>
                                <p className="meta mt-0.5">
                                    Tell your instructor so they can check it and unlock the course.
                                </p>
                            </div>
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-surface-sunken text-ink-muted">
                                <Receipt size={18} aria-hidden="true" />
                            </span>
                        </div>

                        {payment.status === 'pending' ? (
                            <div className="flex gap-3 border-t border-line px-4 py-4">
                                <CheckCircle size={18} className="mt-0.5 shrink-0 text-brand" weight="fill" aria-hidden="true" />
                                <div>
                                    <p className="text-[13px] font-medium text-ink">Payment notice sent</p>
                                    <p className="meta mt-1">
                                        Your instructor will confirm it from the course roster. The lessons open after that.
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <form onSubmit={submitManual} className="flex flex-col gap-3 border-t border-line p-4">
                                <label className="label" htmlFor="payment-reference">
                                    Payment reference <span className="font-normal text-ink-muted">(optional)</span>
                                </label>
                                <input
                                    id="payment-reference"
                                    className="input"
                                    value={form.data.payment_reference}
                                    onChange={(event) => form.setData('payment_reference', event.target.value)}
                                    placeholder="Transfer or receipt number"
                                    maxLength={190}
                                    disabled={form.processing || payment.course_id === null}
                                />
                                {form.errors.payment_reference ? (
                                    <p className="error" role="alert">
                                        {form.errors.payment_reference}
                                    </p>
                                ) : null}
                                <div className="flex flex-wrap items-center gap-3">
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={form.processing || payment.course_id === null}
                                    >
                                        {form.processing ? 'Sending' : 'I have paid'}
                                    </Button>
                                    <p className="meta">
                                        This does not confirm the payment by itself — your instructor reviews it.
                                    </p>
                                </div>
                            </form>
                        )}
                    </section>
                </div>

                <aside className="flex flex-col gap-4 lg:sticky lg:top-20">
                    <section className="card p-4" aria-labelledby="summary-heading">
                        <p className="eyebrow">Order summary</p>
                        <h2 id="summary-heading" className="mt-1.5 text-[16px] font-semibold text-ink">
                            {course.title}
                        </h2>
                        <p className="meta mt-1">{course.instructor ?? 'Self-paced course'}</p>

                        <dl className="mt-4 flex flex-col gap-2 border-t border-line pt-3 text-[13px]">
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-ink-muted">Course price</dt>
                                <dd className="font-semibold text-ink tabular-nums">{label}</dd>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-ink-muted">Status</dt>
                                <dd className="font-medium text-ink">{payment.status_label}</dd>
                            </div>
                        </dl>

                        <div className="mt-4 rounded-xl border border-line bg-surface-sunken/60 p-3">
                            <p className="flex items-center gap-1.5 text-[12.5px] font-medium text-ink">
                                <LockKey size={14} aria-hidden="true" />
                                What unlocks
                            </p>
                            <ul className="mt-2 flex flex-col gap-1.5 text-[12px] text-ink-muted">
                                <li>Every published lesson in the course</li>
                                <li>Lesson notes, videos and files</li>
                                <li>Your checks and progress tracking</li>
                            </ul>
                        </div>

                        <Link href={routes.student.course(course.id)} className="btn btn-outline mt-4 w-full justify-center">
                            Back to course
                            <ArrowRight size={14} aria-hidden="true" />
                        </Link>
                    </section>

                    <p className="meta flex items-start gap-2 px-1">
                        <ShieldCheck size={15} className="mt-0.5 shrink-0 text-brand" aria-hidden="true" />
                        Stripe handles card payments. Cognita stores only the payment status, never your card details.
                    </p>
                </aside>
            </div>
        </>
    );
}
