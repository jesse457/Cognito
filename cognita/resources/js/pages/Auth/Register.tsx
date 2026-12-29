import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight } from '@phosphor-icons/react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import { Field, TextInput } from '@/components/ui/Field';
import GoogleLogo from '@/components/ui/GoogleLogo';
import { routes } from '@/lib/routes';

/**
 * The registration page.
 *
 * Submitting creates a student account. Password fields are cleared
 * when the form finishes.
 *
 * @param props - Page props.
 * @param props.googleEnabled - Whether the Google sign-in button is available.
 * @returns The registration form.
 */
export default function Register({ googleEnabled = false }: { googleEnabled?: boolean }) {
    const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
    const errors = form.errors;

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.post(routes.register, { onFinish: () => form.reset('password', 'password_confirmation') });
    }

    return (
        <>
            <Head title="Create account" />

            <div className="card p-5 shadow-float">
                <h1 className="text-[17px] font-semibold tracking-[-0.02em]">Create your account</h1>
                <p className="page-sub">Set up your account to start courses, join classes, and track your progress.</p>

                <form onSubmit={submit} className="mt-5 flex flex-col gap-4">
                    <Field label="Full name" error={errors.name}>
                        {(id) => (
                            <TextInput
                                id={id}
                                name="name"
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                autoComplete="name"
                                placeholder="Mateo Rivera"
                                invalid={Boolean(errors.name)}
                                autoFocus
                            />
                        )}
                    </Field>

                    <Field label="Email address" error={errors.email}>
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
                            />
                        )}
                    </Field>

                    <Field label="Password" error={errors.password} hint="At least 8 characters.">
                        {(id) => (
                            <TextInput
                                id={id}
                                type="password"
                                name="password"
                                value={form.data.password}
                                onChange={(event) => form.setData('password', event.target.value)}
                                autoComplete="new-password"
                                invalid={Boolean(errors.password)}
                            />
                        )}
                    </Field>

                    <Field label="Confirm password">
                        {(id) => (
                            <TextInput
                                id={id}
                                type="password"
                                name="password_confirmation"
                                value={form.data.password_confirmation}
                                onChange={(event) => form.setData('password_confirmation', event.target.value)}
                                autoComplete="new-password"
                            />
                        )}
                    </Field>

                    <Button
                        type="submit"
                        variant="primary"
                        loading={form.processing}
                        className="mt-1 h-10 w-full text-[14px]"
                        disabled={form.processing}
                    >
                        {form.processing ? 'Creating account…' : 'Create account'}
                        {form.processing ? null : <ArrowRight size={16} weight="bold" aria-hidden="true" />}
                    </Button>
                </form>

                {googleEnabled ? (
                    <>
                        <div className="my-5 flex items-center gap-3" aria-hidden="true">
                            <span className="h-px flex-1 bg-line" />
                            <span className="meta">or</span>
                            <span className="h-px flex-1 bg-line" />
                        </div>
                        <a
                            href={routes.googleRedirect}
                            className="btn btn-outline h-10 w-full justify-center text-[13.5px]"
                        >
                            <GoogleLogo />
                            Continue with Google
                        </a>
                    </>
                ) : null}

                <p className="mt-5 text-sm text-ink-muted">
                    Already have an account?{' '}
                    <Link href={routes.login} className="font-medium text-brand hover:underline">
                        Sign in
                    </Link>
                </p>
            </div>
        </>
    );
}
