import type { Icon } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import ProgressRing from './ProgressRing';

type StatTone = 'brand' | 'info' | 'pink' | 'orange' | 'violet' | 'live';

interface RingStatProps {
    icon: Icon;
    label: string;
    value: ReactNode;
    hint?: string;
    progress?: number;
    tone?: StatTone;
}

const ICON_TONES: Record<StatTone, string> = {
    brand: 'bg-brand-soft text-brand',
    info: 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400',
    pink: 'bg-pink-50 text-pink-500 dark:bg-pink-500/10 dark:text-pink-400',
    orange: 'bg-orange-50 text-orange-500 dark:bg-orange-500/10 dark:text-orange-400',
    violet: 'bg-violet-50 text-violet-500 dark:bg-violet-500/10 dark:text-violet-400',
    live: 'bg-live-soft text-live',
};

/**
 * One statistic row on a dashboard card.
 *
 * The row shows an icon, a label, an optional hint, and a progress ring
 * with a value in the middle.
 *
 * @param props - Row icon, label, value, and ring settings.
 * @param props.icon - The icon shown at the start of the row.
 * @param props.label - The label shown beside the icon.
 * @param props.value - The number or short label shown in the middle of the ring.
 * @param props.hint - Optional text shown under the label.
 * @param props.progress - How much of the ring is filled, from 0 to 100. Defaults to a full ring.
 * @param props.tone - The color used for the icon background and the ring. Defaults to brand.
 * @returns The statistic row element.
 */
export default function RingStat({ icon: Glyph, label, value, hint, progress, tone = 'brand' }: RingStatProps) {
    return (
        <div className="flex items-center gap-3.5">
            <span
                className={cn(
                    'flex h-11 w-11 shrink-0 items-center justify-center rounded-full',
                    ICON_TONES[tone],
                )}
            >
                <Glyph size={20} weight="duotone" aria-hidden="true" />
            </span>

            <div className="min-w-0 flex-1">
                <p className="truncate text-[13.5px] font-medium text-ink">{label}</p>
                {hint === undefined ? null : <p className="mt-0.5 truncate text-[11.5px] text-ink-soft">{hint}</p>}
            </div>

            <ProgressRing value={progress ?? 100} label={value} tone={tone} />
        </div>
    );
}
