import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface SectionCardProps {
    title: ReactNode;
    subtitle?: ReactNode;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
    headerClassName?: string;
    bodyClassName?: string;
}

/**
 * A dashboard card with a standard header.
 *
 * The header shows a title, an optional subtitle, and an optional action.
 * The body content is given as children.
 *
 * @param props - Card header content, body content, and classes.
 * @param props.title - The card heading.
 * @param props.subtitle - Optional text shown under the heading.
 * @param props.action - Optional action shown at the right of the header.
 * @param props.children - The card body content.
 * @param props.className - Optional extra classes for the card.
 * @param props.headerClassName - Optional extra classes for the header.
 * @param props.bodyClassName - Optional classes for the body wrapper.
 * @returns The card element.
 */
export default function SectionCard({
    title,
    subtitle,
    action,
    children,
    className,
    headerClassName,
    bodyClassName,
}: SectionCardProps) {
    return (
        <section className={cn('card min-w-0 max-w-full overflow-hidden', className)}>
            <div
                className={cn(
                    'flex min-w-0 flex-wrap items-start justify-between gap-3 px-5 pt-5 pb-4',
                    headerClassName,
                )}
            >
                <div className="min-w-0 max-w-full">
                    <h2 className="text-[15px] font-semibold tracking-[-0.01em] text-ink">{title}</h2>
                    {subtitle === undefined ? null : <p className="meta mt-0.5">{subtitle}</p>}
                </div>
                {action === undefined ? null : (
                    <div className="ml-auto min-w-0 max-w-full shrink-0">{action}</div>
                )}
            </div>

            <div className={bodyClassName}>{children}</div>
        </section>
    );
}
