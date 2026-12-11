import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type RingTone = 'brand' | 'live' | 'warn' | 'mentor' | 'info' | 'pink' | 'orange' | 'violet';

interface ProgressRingProps {
    value: number;
    label?: ReactNode;
    size?: 'sm' | 'md' | 'lg';
    tone?: RingTone;
    className?: string;
}

const TONES: Record<RingTone, string> = {
    brand: 'text-brand',
    live: 'text-live',
    warn: 'text-warn',
    mentor: 'text-mentor',
    info: 'text-sky-500',
    pink: 'text-pink-500',
    orange: 'text-orange-500',
    violet: 'text-violet-500',
};

const SIZES = {
    sm: { box: 'h-10 w-10', text: 'text-[10px]' },
    md: { box: 'h-11 w-11', text: 'text-[10.5px]' },
    lg: { box: 'h-14 w-14', text: 'text-[13px]' },
} as const;

/**
 * A circular progress indicator.
 *
 * The fill shows how much of a total is complete. The value is clamped to
 * the range 0 to 100. When label is omitted, the rounded value is shown in
 * the middle of the ring.
 *
 * @param props - Ring value, label, size, and color.
 * @param props.value - How much of the ring is filled, from 0 to 100.
 * @param props.label - The content shown in the middle of the ring. Defaults to the rounded value.
 * @param props.size - The size of the ring. Defaults to md.
 * @param props.tone - The color of the ring. Defaults to brand.
 * @param props.className - Optional extra classes for the ring.
 * @returns The progress ring element.
 */
export default function ProgressRing({ value, label, size = 'md', tone = 'brand', className }: ProgressRingProps) {
    const clamped = Math.min(100, Math.max(0, value));
    const dimensions = SIZES[size];

    return (
        <span
            className={cn(
                'relative inline-flex shrink-0 items-center justify-center',
                dimensions.box,
                TONES[tone],
                className,
            )}
        >
            <svg viewBox="0 0 40 40" className="absolute inset-0 h-full w-full -rotate-90" aria-hidden="true">
                <circle cx="20" cy="20" r="17" fill="none" strokeWidth="3.5" className="stroke-line" />
                <circle
                    cx="20"
                    cy="20"
                    r="17"
                    fill="none"
                    strokeWidth="3.5"
                    strokeLinecap="round"
                    pathLength={100}
                    strokeDasharray="100"
                    strokeDashoffset={100 - clamped}
                    className="stroke-current transition-[stroke-dashoffset] duration-500 ease-out"
                />
            </svg>
            <span className={cn('relative z-10 max-w-[32px] truncate font-semibold tabular', dimensions.text)}>
                {label ?? Math.round(clamped)}
            </span>
        </span>
    );
}
