import { cn, initialsOf } from '@/lib/utils';

/**
 * Shows a user's initials in a circle.
 *
 * @param props - User name, size, and color.
 * @param props.name - The name to take the initials from.
 * @param props.size - The size of the circle. Defaults to md.
 * @param props.tone - The color of the circle. Defaults to brand.
 * @param props.className - Optional extra classes for the circle.
 * @returns The avatar element.
 */
export default function Avatar({
    name,
    size = 'md',
    tone = 'brand',
    className,
}: {
    name: string;
    size?: 'sm' | 'md' | 'lg';
    tone?: 'brand' | 'neutral' | 'stage';
    className?: string;
}) {
    const sizes = {
        sm: 'h-7 w-7 text-[11px]',
        md: 'h-9 w-9 text-[13px]',
        lg: 'h-12 w-12 text-sm',
    } as const;

    const tones = {
        brand: 'bg-brand-soft text-brand',
        neutral: 'bg-surface-sunken text-ink-muted',
        stage: 'bg-stage-ink/12 text-stage-ink',
    } as const;

    return (
        <span className={cn('flex shrink-0 items-center justify-center rounded-full font-semibold', sizes[size], tones[tone], className)} aria-hidden="true">
            {initialsOf(name)}
        </span>
    );
}
