import { Link } from '@inertiajs/react';
import type { Icon } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface StatProps {
    /** What the number counts — read first, so keep it short. */
    label: string;
    /** The number itself, already formatted by the server when it is a duration. */
    value: ReactNode;
    /** One line of context: the window it covers, or what it is made of. */
    hint?: ReactNode;
    icon?: Icon;
    /** `live` tints the number and is reserved for rooms open right now. */
    tone?: 'neutral' | 'live';
    /** Makes the whole tile a link to the page that explains the number. */
    href?: string;
    /** Replaces the label colour, for a tile that means something special. */
    labelClassName?: string;
    /** Optional share of a known total, shown as a hairline bar under the value. */
    progress?: number;
}

/**
 * One number on a dashboard.
 *
 * The anatomy is fixed so four of these read as one row rather than four
 * unrelated cards: label, value, context, icon. The value is the only element
 * that changes size, and the hint always says what the number is measuring —
 * a count with no window ("12 sessions") is not a metric anyone can act on.
 *
 * The tile carries no border of its own; the `.kpi-row` around it draws the
 * rules, so the row reads as one instrument rather than four boxes.
 */
export default function Stat({
    label,
    value,
    hint,
    icon: Glyph,
    tone = 'neutral',
    href,
    labelClassName,
    progress,
}: StatProps) {
    const tile = (
        <div className={cn('stat', href !== undefined && 'transition hover:bg-surface-sunken/60')}>
            <div className="flex items-start justify-between gap-3">
                <p className={cn('flex items-center gap-1.5 text-[11.5px] font-medium tracking-[0.01em] text-ink-soft uppercase', labelClassName)}>
                    {tone === 'live' ? (
                        <span className="relative flex size-1.5" aria-hidden="true">
                            <span className="absolute inline-flex size-full animate-ping rounded-full bg-live opacity-60" />
                            <span className="relative inline-flex size-1.5 rounded-full bg-live" />
                        </span>
                    ) : null}
                    {label}
                </p>
                {Glyph ? (
                    <span className="flex size-6 shrink-0 items-center justify-center rounded-md bg-surface-sunken text-ink-soft">
                        <Glyph size={14} aria-hidden="true" />
                    </span>
                ) : null}
            </div>

            <p className={cn('stat-value leading-none', tone === 'live' && 'text-live')}>{value}</p>

            {progress === undefined ? null : (
                <div
                    className="mt-0.5 h-0.5 overflow-hidden rounded-full bg-surface-sunken"
                    role="progressbar"
                    aria-valuenow={Math.round(progress)}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-label={`${label} share`}
                >
                    <div
                        className={cn('h-full rounded-full', tone === 'live' ? 'bg-live' : 'bg-brand')}
                        style={{ width: `${Math.min(100, Math.max(0, progress))}%` }}
                    />
                </div>
            )}

            {hint !== undefined ? <p className="meta leading-snug">{hint}</p> : null}
        </div>
    );

    if (href === undefined) {
        return tile;
    }

    return (
        <Link
            href={href}
            className="block focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand justify-center"
        >
            {tile}
        </Link>
    );
}
