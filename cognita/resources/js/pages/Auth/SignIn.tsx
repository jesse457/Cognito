import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Eye, EyeSlash, GoogleLogo, GraduationCap, WarningCircle } from '@phosphor-icons/react';
import { useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import Button from '@/components/ui/Button';
import { Field, TextInput } from '@/components/ui/Field';
import { routes } from '@/lib/routes';
import type { SharedProps } from '@/types';

/**
 * The sign-in page.
 *
 * Submitting shows a loading spinner on the button and disables the form
 * until the server answers. A wrong email or password is reported in a
 * summary box at the top of the form and under the password field.
 *
 * @param props - Page props.
 * @param props.googleEnabled - Whether the Google sign-in button is available.
 * @returns The sign-in form inside the guest layout.
 */
export default function SignIn({ googleEnabled = false }: { googleEnabled?: boolean }) {
    const form = useForm({ email: '', password: '', remember: false as boolean });
    const { flash } = usePage<SharedProps>().props;
    const errors = form.errors;
    const [showPassword, setShowPassword] = useState(false);
    const [capsLock, setCapsLock] = useState(false);

    const emailError = errors.email ?? '';
    const rateLimited = emailError.includes('attempts');
    const failedSignIn =
        emailError !== '' &&
        !rateLimited &&
        !emailError.toLowerCase().includes('valid') &&
        !emailError.toLowerCase().includes('required');
    const processing = form.processing;

    function submit(event: FormEvent): void {
        event.preventDefault();

        if (processing) {
            return;
        }

        form.post(routes.login, { onFinish: () => form.reset('password') });
    }

    function trackCapsLock(event: KeyboardEvent<HTMLInputElement>): void {
        setCapsLock(event.getModifierState?.('CapsLock') ?? false);
    }

    return (
        <>
            <Head title="Sign in" />

            <div className="card overflow-hidden shadow-float">
                <div className="border-b border-line bg-surface-sunken/50 px-6 pt-6 pb-5">
                    <div className="flex items-center gap-3">
                        <span
                            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand text-white shadow-sm"
                            aria-hidden="true"
                        >
                            <GraduationCap size={20} weight="fill" aria-hidden="true" />
                        </span>
                        <div className="min-w-0">
                            <h1 className="text-[18px] leading-tight font-semibold tracking-[-0.02em]">Welcome back</h1>
                            <p className="text-[12.5px] text-ink-muted">Sign in to Cognita</p>
                        </div>
                    </div>
                    <p className="mt-3.5 text-[13px] leading-relaxed text-ink-muted">
                        One account for teaching, studying and joining live classes.
                    </p>
                </div>

                <form onSubmit={submit} className="flex flex-col gap-4 px-6 py-5" noValidate>
                    {flash?.error ? (
                        <p
                            role="alert"
                            className="flex items-start gap-2 rounded-lg border border-danger/25 bg-danger-soft/60 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-danger"
                        >
                            <WarningCircle size={15} weight="fill" className="mt-px shrink-0" aria-hidden="true" />
                            {flash.error}
                        </p>
                    ) : failedSignIn || rateLimited ? (
                        <p
                            role="alert"
                            className="flex items-start gap-2 rounded-lg border border-danger/25 bg-danger-soft/60 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-danger"
                        >
                            <WarningCircle size={15} weight="fill" className="mt-px shrink-0" aria-hidden="true" />
                            {rateLimited
                                ? 'Too many sign-in attempts. Please wait a minute, then try again.'
                                : 'That email and password do not match our records. Check both and try again.'}
                        </p>
                    ) : null}

                    <Field label="Email address" error={failedSignIn || rateLimited ? undefined : errors.email}>
                        {(id) => (
                            <TextInput
                                id={id}
                                type="email"
                                name="email"
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                                autoComplete="email"
                                placeholder="you@school.edu"
                                invalid={Boolean(errors.email)}
                                disabled={processing}
                                autoFocus
                            />
                        )}
                    </Field>

                    <Field label="Password" error={errors.password}>
                        {(id) => (
                            <div className="relative">
                                <TextInput
                                    id={id}
                                    type={showPassword ? 'text' : 'password'}
                                    name="password"
                                    value={form.data.password}
                                    onChange={(event) => form.setData('password', event.target.value)}
                                    onKeyUp={trackCapsLock}
                                    onKeyDown={trackCapsLock}
                                    autoComplete="current-password"
                                    invalid={Boolean(errors.password)}
                                    disabled={processing}
                                    className="pr-11"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((current) => !current)}
                                    disabled={processing}
                                    aria-label={showPassword ? 'Hide password' : 'Show password'}
                                    aria-pressed={showPassword}
                                    className="absolute top-1/2 right-1.5 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface-sunken hover:text-ink disabled:opacity-50"
                                >
                                    {showPassword ? (
                                        <EyeSlash size={17} aria-hidden="true" />
                                    ) : (
                                        <Eye size={17} aria-hidden="true" />
                                    )}
                                </button>
                            </div>
                        )}
                    </Field>

                    <div className="-mt-1 flex justify-end">
                        <Link
                            href={routes.passwordRequest}
                            className="text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong hover:underline"
                        >
                            Forgot password?
                        </Link>
                    </div>

                    {capsLock ? (
                        <p className="flex items-center gap-1.5 text-[12px] text-warn" role="status">
                            <WarningCircle size={13} weight="fill" aria-hidden="true" />
                            Caps Lock is on.
                        </p>
                    ) : null}

                    <label className="flex cursor-pointer items-center gap-2 text-[12.5px] text-ink-muted">
                        <input
                            type="checkbox"
                            checked={form.data.remember}
                            onChange={(event) => form.setData('remember', event.target.checked)}
                            disabled={processing}
                            className="h-4 w-4 rounded border-line-strong accent-brand"
                        />
                        Keep me signed in on this device
                    </label>

                    <Button
                        type="submit"
                        variant="primary"
                        loading={processing}
                        disabled={processing}
                        className="mt-1 h-10 w-full text-[14px]"
                    >
                        {processing ? 'Signing in…' : 'Sign in'}
                        {processing ? null : <ArrowRight size={16} weight="bold" aria-hidden="true" />}
                    </Button>

                    <span className="sr-only" role="status" aria-live="polite">
                        {processing ? 'Signing in, please wait.' : ''}
                    </span>
                </form>

                {googleEnabled ? (
                    <div className="px-6 pb-5">
                        <a
                            href={routes.googleRedirect}
                            className="btn btn-outline h-10 w-full justify-center text-[13.5px]"
                        >
                            <GoogleLogo size={17} weight="bold" aria-hidden="true" />
                            Continue with Google
                        </a>
                    </div>
                ) : null}

                <div className="border-t border-line bg-surface-sunken/40 px-6 py-4 text-center text-[13px] text-ink-muted">
                    New to Cognita?{' '}
                    <Link
                        href={routes.register}
                        className="font-medium text-brand transition-colors hover:text-brand-strong hover:underline"
                    >
                        Create a student account
                    </Link>
                </div>
            </div>

            {import.meta.env.DEV ? (
                <details className="mt-3 rounded-xl border border-line bg-surface/60 px-4 py-3 text-[12px] text-ink-muted">
                    <summary className="cursor-pointer font-medium text-ink-muted select-none">
                        Local demo accounts
                    </summary>
                    <ul className="mt-2 space-y-1 font-mono text-[11px]">
                        <li>admin@cognita.test · password</li>
                        <li>instructor@cognita.test · password</li>
                        <li>student1@cognita.test · password</li>
                    </ul>
                    <p className="mt-2">Class key for the seeded class: PHY101</p>
                </details>
            ) : null}
        </>
    );
}
