import { Link } from '@inertiajs/react';
import type { Icon } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Props for Stat.
 *
 * @property label - The short label that says what the value counts.
 * @property value - The value to show. Durations are formatted by the server before they are passed in.
 * @property hint - Optional line of context under the value, such as the time window it covers or what the value is made of.
 * @property icon - Optional icon shown at the top right of the tile.
 * @property tone - When set to live, the value is shown in the live color. Use this only for rooms that are open now. Defaults to neutral.
 * @property href - Optional URL. When set, the whole tile links to the page for the value.
 * @property labelClassName - Optional extra classes for the label element, replacing its default color.
 * @property progress - Optional share of a known total, from 0 to 100. Shown as a bar under the value.
 */
interface StatProps {
    label: string;
    value: ReactNode;
    hint?: ReactNode;
    icon?: Icon;
    tone?: 'neutral' | 'live';
    href?: string;
    labelClassName?: string;
    progress?: number;
}

/**
 * One statistic on a dashboard.
 *
 * The tile shows a label, a value, an optional progress bar, an optional
 * hint, and an optional icon, in that order. The tile has no border of its
 * own. The surrounding row draws the dividers between tiles.
 *
 * @param props - Statistic label, value, hint, and link.
 * @param props.label - The short label that says what the value counts.
 * @param props.value - The value to show.
 * @param props.hint - Optional line of context under the value.
 * @param props.icon - Optional icon shown at the top right of the tile.
 * @param props.tone - When set to live, the value is shown in the live color. Defaults to neutral.
 * @param props.href - Optional URL. When set, the whole tile links to the page for the value.
 * @param props.labelClassName - Optional extra classes for the label element.
 * @param props.progress - Optional share of a known total, from 0 to 100, shown as a bar under the value.
 * @returns The statistic tile, wrapped in a link when href is set.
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
                <p className={cn('flex min-w-0 items-center gap-1.5 text-[11.5px] leading-snug font-medium tracking-[0.01em] text-ink-soft uppercase', labelClassName)}>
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
            className="block min-w-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand justify-center"
        >
            {tile}
        </Link>
    );
}
