import type { Icon } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import ProgressRing from './ProgressRing';

type StatTone = 'brand' | 'info' | 'pink' | 'orange' | 'violet' | 'live';

interface RingStatProps {
    icon: Icon;
    label: string;
    /** The number or short label that sits inside the ring. */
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

/** One line of a dashboard stat card: a soft icon, a label, and a ring value. */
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
