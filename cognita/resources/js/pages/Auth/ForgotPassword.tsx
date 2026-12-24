import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, EnvelopeSimple } from '@phosphor-icons/react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import { Field, TextInput } from '@/components/ui/Field';
import BackLink from '@/components/ui/BackLink';
import { routes } from '@/lib/routes';

/**
 * The forgotten password page.
 *
 * The form asks for an email address and asks the server to send a reset
 * link. The same generic message is shown whether or not an account exists.
 *
 * @param props.status - A broker status message returned after a request.
 * @returns The reset request form inside the guest layout.
 */
export default function ForgotPassword({ status }: { status?: string | null }) {
    const form = useForm({ email: '' });
    const processing = form.processing;

    function submit(event: FormEvent): void {
        event.preventDefault();

        if (processing) {
            return;
        }

        form.post(routes.passwordEmail);
    }

    return (
        <>
            <Head title="Forgot password" />

            <div className="card overflow-hidden shadow-float">
                <div className="border-b border-line bg-surface-sunken/50 px-6 pt-6 pb-5">
                    <div className="flex items-center gap-3">
                        <span
                            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand text-white shadow-sm"
                            aria-hidden="true"
                        >
                            <EnvelopeSimple size={20} weight="fill" aria-hidden="true" />
                        </span>
                        <div className="min-w-0">
                            <h1 className="text-[18px] leading-tight font-semibold tracking-[-0.02em]">
                                Reset your password
                            </h1>
                            <p className="text-[12.5px] text-ink-muted">We will email you a secure link.</p>
                        </div>
                    </div>
                    <p className="mt-3.5 text-[13px] leading-relaxed text-ink-muted">
                        Enter the email address on your account and we will send a link to choose a new password.
                    </p>
                </div>

                <form onSubmit={submit} className="flex flex-col gap-4 px-6 py-5" noValidate>
                    {status ? (
                        <p
                            role="status"
                            className="rounded-lg border border-brand/25 bg-brand-soft/60 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-brand-strong"
                        >
                            {status}
                        </p>
                    ) : null}

                    <Field label="Email address" error={form.errors.email}>
                        {(id) => (
                            <TextInput
                                id={id}
                                type="email"
                                name="email"
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                                autoComplete="email"
                                placeholder="you@school.edu"
                                invalid={Boolean(form.errors.email)}
                                disabled={processing}
                                autoFocus
                            />
                        )}
                    </Field>

                    <Button
                        type="submit"
                        variant="primary"
                        loading={processing}
                        disabled={processing}
                        className="mt-1 h-10 w-full text-[14px]"
                    >
                        {processing ? 'Sending…' : 'Send reset link'}
                        {processing ? null : <ArrowRight size={16} weight="bold" aria-hidden="true" />}
                    </Button>
                </form>

                <div className="border-t border-line bg-surface-sunken/40 px-6 py-4 text-center text-[13px] text-ink-muted">
                    <BackLink
                        fallback={routes.login}
                        className="inline-flex items-center gap-1.5 font-medium text-brand transition-colors hover:text-brand-strong hover:underline"
                    >
                        <ArrowLeft size={14} aria-hidden="true" />
                        Back to sign in
                    </BackLink>
                </div>
            </div>
        </>
    );
}
