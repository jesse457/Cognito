import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Variant = 'primary' | 'tonal' | 'outline' | 'quiet' | 'danger';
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

export function buttonClass(variant: Variant = 'outline', size: Size = 'md', className?: string): string {
    return cn('btn', variants[variant], sizes[size], className);
}

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: Variant;
    size?: Size;
    /** Shows a spinner and disables the button while the action runs. */
    loading?: boolean;
    children: ReactNode;
}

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
