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

/** A dashboard card with one consistent header: title, optional context, action. */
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
        <section className={cn('card overflow-hidden', className)}>
            <div className={cn('flex flex-wrap items-start justify-between gap-3 px-5 pt-5 pb-4', headerClassName)}>
                <div className="min-w-0">
                    <h2 className="text-[15px] font-semibold tracking-[-0.01em] text-ink">{title}</h2>
                    {subtitle === undefined ? null : <p className="meta mt-0.5">{subtitle}</p>}
                </div>
                {action === undefined ? null : <div className="shrink-0">{action}</div>}
            </div>

            <div className={bodyClassName}>{children}</div>
        </section>
    );
}
