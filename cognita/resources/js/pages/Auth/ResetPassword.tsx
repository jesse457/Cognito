import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, LockKey } from '@phosphor-icons/react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import { Field, TextInput } from '@/components/ui/Field';
import BackLink from '@/components/ui/BackLink';
import { routes } from '@/lib/routes';

/**
 * The choose-a-new-password page.
 *
 * The reset token and email arrive from the emailed link. Submitting saves
 * the new password through the framework password broker and signs the user
 * in.
 *
 * @param props.token - The reset token from the emailed link.
 * @param props.email - The email address from the emailed link, when present.
 * @param props.status - A broker status message, when one exists.
 * @returns The new password form inside the guest layout.
 */
export default function ResetPassword({
    token,
    email,
    status,
}: {
    token: string;
    email?: string;
    status?: string | null;
}) {
    const form = useForm({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });
    const processing = form.processing;

    function submit(event: FormEvent): void {
        event.preventDefault();

        if (processing) {
            return;
        }

        form.post(routes.passwordStore, {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    }

    return (
        <>
            <Head title="Choose a new password" />

            <div className="card overflow-hidden shadow-float">
                <div className="border-b border-line bg-surface-sunken/50 px-6 pt-6 pb-5">
                    <div className="flex items-center gap-3">
                        <span
                            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand text-white shadow-sm"
                            aria-hidden="true"
                        >
                            <LockKey size={20} weight="fill" aria-hidden="true" />
                        </span>
                        <div className="min-w-0">
                            <h1 className="text-[18px] leading-tight font-semibold tracking-[-0.02em]">
                                Choose a new password
                            </h1>
                            <p className="text-[12.5px] text-ink-muted">Use at least 8 characters.</p>
                        </div>
                    </div>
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
                                invalid={Boolean(form.errors.email)}
                                disabled={processing}
                            />
                        )}
                    </Field>

                    <Field label="New password" error={form.errors.password} hint="At least 8 characters.">
                        {(id) => (
                            <TextInput
                                id={id}
                                type="password"
                                name="password"
                                value={form.data.password}
                                onChange={(event) => form.setData('password', event.target.value)}
                                autoComplete="new-password"
                                invalid={Boolean(form.errors.password)}
                                disabled={processing}
                                autoFocus
                            />
                        )}
                    </Field>

                    <Field label="Confirm new password">
                        {(id) => (
                            <TextInput
                                id={id}
                                type="password"
                                name="password_confirmation"
                                value={form.data.password_confirmation}
                                onChange={(event) => form.setData('password_confirmation', event.target.value)}
                                autoComplete="new-password"
                                disabled={processing}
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
                        {processing ? 'Saving…' : 'Save password'}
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
