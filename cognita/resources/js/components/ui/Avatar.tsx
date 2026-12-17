import { cn, initialsOf } from '@/lib/utils';

/**
 * Shows a user's profile photo, or their initials when no photo is set.
 *
 * @param props - User name, photo URL, size, and color.
 * @param props.name - The name to take the initials from.
 * @param props.src - Optional profile photo URL. When set, the photo is shown instead of the initials.
 * @param props.size - The size of the circle. Defaults to md.
 * @param props.tone - The color of the initials circle. Defaults to brand.
 * @param props.className - Optional extra classes for the circle.
 * @returns The avatar element.
 */
export default function Avatar({
    name,
    src,
    size = 'md',
    tone = 'brand',
    className,
}: {
    name: string;
    src?: string | null;
    size?: 'sm' | 'md' | 'lg' | 'xl';
    tone?: 'brand' | 'neutral' | 'stage';
    className?: string;
}) {
    const sizes = {
        sm: 'h-7 w-7 text-[11px]',
        md: 'h-9 w-9 text-[13px]',
        lg: 'h-12 w-12 text-sm',
        xl: 'h-20 w-20 text-xl',
    } as const;

    const tones = {
        brand: 'bg-brand-soft text-brand',
        neutral: 'bg-surface-sunken text-ink-muted',
        stage: 'bg-stage-ink/12 text-stage-ink',
    } as const;

    return (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center overflow-hidden rounded-full font-semibold',
                sizes[size],
                src ? 'bg-surface-sunken' : tones[tone],
                className,
            )}
            aria-hidden="true"
        >
            {src ? <img src={src} alt="" className="size-full object-cover" /> : initialsOf(name)}
        </span>
    );
}
