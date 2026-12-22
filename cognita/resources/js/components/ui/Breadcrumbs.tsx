import { Link } from '@inertiajs/react';
import { ArrowLeft } from '@phosphor-icons/react';
import { Fragment } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export interface BreadcrumbItem {
    label: ReactNode;
    href?: string;
}

interface BreadcrumbsProps {
    items: BreadcrumbItem[];
    className?: string;
}

/**
 * Shows the shared sub-page breadcrumb: a back arrow on the first parent
 * link, followed by slash-separated parent links and the current page.
 *
 * @param props.items - Ordered breadcrumb items from parent to current page.
 * @param props.className - Optional extra classes for the navigation element.
 * @returns The breadcrumb navigation.
 */
export default function Breadcrumbs({ items, className }: BreadcrumbsProps) {
    return (
        <nav
            aria-label="Breadcrumb"
            className={cn('no-print flex flex-wrap items-center gap-2 text-sm text-ink-muted', className)}
        >
            {items.map((item, index) => {
                const first = index === 0;
                const last = index === items.length - 1;

                return (
                    <Fragment key={index}>
                        {index > 0 ? (
                            <span className="text-ink-soft" aria-hidden="true">
                                /
                            </span>
                        ) : null}
                        {item.href === undefined ? (
                            <span
                                aria-current={last ? 'page' : undefined}
                                className={cn('text-[13px]', last ? 'font-medium text-ink' : 'text-ink-muted')}
                            >
                                {item.label}
                            </span>
                        ) : (
                            <Link
                                href={item.href}
                                className="inline-flex items-center gap-1.5 text-[13px] font-medium text-ink-muted transition-colors hover:text-ink"
                            >
                                {first ? <ArrowLeft size={14} aria-hidden="true" /> : null}
                                {item.label}
                            </Link>
                        )}
                    </Fragment>
                );
            })}
        </nav>
    );
}
