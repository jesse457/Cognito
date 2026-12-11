import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * The visual style of a button.
 */
type Variant = 'primary' | 'tonal' | 'outline' | 'quiet' | 'danger';

/**
 * The size of a button.
 */
type Size = 'sm' | 'md';

const variants: Record<Variant, string> = {
    primary: 'btn-primary',
    tonal: 'btn-tonal',
    outline: 'btn-outline',
    quiet: 'btn-quiet',
    danger: 'btn-danger',
};

const sizes: Record<Size, string> = {
    sm: 'btn-sm',
    md: '',
};

/**
 * Returns the CSS classes for a button with the given style and size.
 *
 * @param variant - The visual style of the button. Defaults to outline.
 * @param size - The size of the button. Defaults to md.
 * @param className - Optional extra classes to add.
 * @returns The button class string.
 */
export function buttonClass(variant: Variant = 'outline', size: Size = 'md', className?: string): string {
    return cn('btn', variants[variant], sizes[size], className);
}

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: Variant;
    size?: Size;
    loading?: boolean;
    children: ReactNode;
}

/**
 * A button with a visual style, a size, and an optional loading state.
 *
 * While loading is true, a spinner is shown and the button is disabled.
 *
 * @param props - Button attributes, style, size, and loading state.
 * @param props.variant - The visual style of the button. Defaults to outline.
 * @param props.size - The size of the button. Defaults to md.
 * @param props.loading - When true, a spinner is shown and the button is disabled while the action runs.
 * @param props.children - The button label and content.
 * @returns The button element.
 */
export default function Button({ variant = 'outline', size = 'md', className, loading = false, children, ...props }: ButtonProps) {
    return (
        <button
            {...props}
            type={props.type ?? 'button'}
            disabled={loading || props.disabled}
            aria-busy={loading || undefined}
            className={buttonClass(variant, size, className)}
        >
            {loading ? (
                <span
                    className="size-3.5 shrink-0 animate-spin rounded-full border-2 border-current border-t-transparent"
                    aria-hidden="true"
                />
            ) : null}
            {children}
        </button>
    );
}
