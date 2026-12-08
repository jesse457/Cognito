import { Link } from '@inertiajs/react';
import { ArrowRightIcon } from '@phosphor-icons/react';
import { routes } from '@/lib/routes';

/**
 * The card at the bottom of the dashboard sidebar.
 *
 * The community lives on its own surface with its own shell, so this is the
 * one door to it from inside a dashboard.
 */
export default function SidebarWidget() {
    return (
        <div className="mx-auto mb-6 w-full max-w-60 rounded-2xl border border-line bg-surface-sunken px-4 py-5">
            <h3 className="text-[13.5px] font-semibold text-ink">Community</h3>
            <p className="mt-1.5 mb-4 text-[12.5px] leading-relaxed text-ink-muted">
                Ask questions, share answers and find study groups.
            </p>
            <Link
                href={routes.questions.index}
                className="flex items-center justify-center gap-1.5 rounded-lg bg-brand px-2.5 py-2 text-[13px] font-medium text-brand-ink transition-colors hover:bg-brand-strong"
            >
                Open community
                <ArrowRightIcon className="size-4" />
            </Link>
        </div>
    );
}
