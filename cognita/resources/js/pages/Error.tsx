import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, House } from '@phosphor-icons/react';
import { routes } from '@/lib/routes';
import type { SharedProps } from '@/types';

interface ErrorProps {
    status: number;
    title: string;
    message: string;
}

/**
 * Shows a friendly error inside the app when a page failed to load.
 *
 * @param props.status - The HTTP status code.
 * @param props.title - A short heading describing the problem.
 * @param props.message - A safe message without internal details.
 * @returns The error card inside the guest layout.
 */
export default function Error({ status, title, message }: ErrorProps) {
    const user = usePage<SharedProps>().props.auth?.user ?? null;
    const homeUrl = user === null ? routes.welcome : routes.dashboard;

    return (
        <>
            <Head title={`${status} — ${title}`} />

            <div className="card p-6 shadow-float">
                <p className="eyebrow">Error {status}</p>
                <p className="mono mt-4 text-[56px] leading-none tracking-[-0.05em] text-ink">{status}</p>
                <h1 className="mt-4 text-[22px] leading-tight font-semibold tracking-[-0.02em]">{title}</h1>
                <p className="mt-2 text-[13.5px] leading-relaxed text-ink-muted">{message}</p>
                <p className="mt-5 rounded-lg bg-surface-sunken px-3 py-2 text-[12px] text-ink-muted">
                    Error code: <span className="mono text-ink">{status}</span>
                </p>

                <div className="mt-6 flex flex-wrap gap-2">
                    <Link href={homeUrl} className="btn btn-primary">
                        <House size={16} weight="bold" aria-hidden="true" />
                        {user === null ? 'Back to Cognita' : 'Back to dashboard'}
                    </Link>
                    <button type="button" className="btn btn-outline" onClick={() => window.location.reload()}>
                        <ArrowLeft size={16} weight="bold" aria-hidden="true" />
                        Try again
                    </button>
                </div>
            </div>

            <p className="mt-3 text-center text-[11.5px] text-ink-soft">
                If this keeps happening, share error code {status} with support.
            </p>
        </>
    );
}
