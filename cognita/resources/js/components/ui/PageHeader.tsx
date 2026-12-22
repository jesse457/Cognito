import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * The standard heading block for a page.
 *
 * The title and description sit on the left, with any primary actions on the
 * right. Index pages use this header so titles, spacing, and actions line up
 * across the app.
 *
 * @param props - The heading text and optional actions.
 * @param props.title - The page title.
 * @param props.description - Optional supporting text under the title.
 * @param props.eyebrow - Optional small label above the title.
 * @param props.actions - Optional actions shown at the trailing edge.
 * @param props.className - Optional extra classes for the header.
 * @returns The page heading block.
 */
export default function PageHeader({
    title,
    description,
    eyebrow,
    actions,
    className,
}: {
    title: string;
    description?: string;
    eyebrow?: string;
    actions?: ReactNode;
    className?: string;
}) {
    return (
        <header className={cn('flex flex-wrap items-start justify-between gap-4', className)}>
            <div className="min-w-0">
                {eyebrow ? <p className="eyebrow">{eyebrow}</p> : null}
                <h1 className={cn('page-title', eyebrow !== undefined && 'mt-1.5')}>{title}</h1>
                {description ? <p className="page-sub">{description}</p> : null}
            </div>

            {actions !== undefined ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
        </header>
    );
}
