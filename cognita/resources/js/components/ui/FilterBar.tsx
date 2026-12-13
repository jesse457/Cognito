import { CaretDown, Funnel } from '@phosphor-icons/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * A filters toggle for index pages.
 *
 * The search box stays visible next to this button. Extra filters (selects,
 * toggles) sit behind the button in a dropdown panel so the list itself
 * stays the focus of the page. A dot on the button shows when filters are
 * applied. The panel opens by default when filters are already applied, so
 * returning to a filtered list still shows what is filtering it.
 *
 * Place this button at the start of the toolbar row, before the search box,
 * so the panel opens towards the page content.
 *
 * @param props - Toggle configuration and the filter controls.
 * @param props.active - True when any filter is applied.
 * @param props.children - The filter controls shown in the panel.
 * @param props.className - Optional extra classes for the wrapper.
 * @returns The toggle button and, when open, the filter panel.
 */
export default function FilterBar({
    active,
    children,
    className,
}: {
    active: boolean;
    children: ReactNode;
    className?: string;
}) {
    const [open, setOpen] = useState(active);

    return (
        <div className={cn('relative shrink-0', className)}>
            <button
                type="button"
                onClick={() => setOpen((current) => !current)}
                aria-expanded={open}
                className={cn(
                    'btn btn-outline relative h-11 gap-1.5 px-3 text-[13px] sm:h-9',
                    active && 'border-brand/40 text-brand hover:text-brand',
                )}
            >
                <Funnel size={15} weight="bold" aria-hidden="true" />
                Filters
                {active ? (
                    <span
                        className="absolute -top-1 -right-1 h-2.5 w-2.5 rounded-full border-2 border-surface bg-brand"
                        aria-hidden="true"
                    />
                ) : null}
                <CaretDown
                    size={12}
                    weight="bold"
                    className={cn('transition-transform duration-150', open && 'rotate-180')}
                    aria-hidden="true"
                />
                <span className="sr-only">{active ? '(filters applied)' : ''}</span>
            </button>

            {open ? (
                <div className="card absolute top-full left-0 z-40 mt-2 flex max-h-[70dvh] w-[min(calc(100vw-2rem),560px)] flex-wrap items-end gap-2.5 overflow-y-auto overscroll-contain p-3 shadow-float">
                    {children}
                </div>
            ) : null}
        </div>
    );
}
