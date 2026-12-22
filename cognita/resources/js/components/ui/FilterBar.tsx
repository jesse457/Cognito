import { CaretDown, Funnel, X } from '@phosphor-icons/react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * The standard filter control for list pages.
 *
 * The trigger shows a funnel icon, the label "Filters", and a badge with the
 * number of applied filters. It opens a popover with a titled header, the
 * filter fields, and a footer with Clear all and Done actions. Filters apply
 * immediately as they are selected; Done closes the panel and Clear all resets
 * every filter. Active filters are also shown as removable chips with
 * FilterIndicators.
 *
 * @param props.activeCount - The number of filters currently applied.
 * @param props.children - The filter fields shown in the popover.
 * @param props.onReset - Clears every applied filter.
 * @param props.align - Which edge of the trigger the popover aligns to on wide screens. Defaults to start.
 * @param props.className - Optional extra classes for the wrapper.
 * @returns The filter trigger and, when open, the filter popover.
 */
export default function FilterBar({
    activeCount,
    children,
    onReset,
    align = 'start',
    className,
}: {
    activeCount: number;
    children: ReactNode;
    onReset: () => void;
    align?: 'start' | 'end';
    className?: string;
}) {
    const panelId = useId();
    const titleId = `${panelId}-title`;
    const rootRef = useRef<HTMLDivElement>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const [open, setOpen] = useState(false);
    const isActive = activeCount > 0;

    useEffect(() => {
        if (!open) {
            return;
        }

        panelRef.current?.focus();

        function onPointerDown(event: PointerEvent): void {
            const target = event.target as Element | null;

            if (target === null || rootRef.current?.contains(target) || target.closest('.select-menu')) {
                return;
            }

            setOpen(false);
        }

        function onKeyDown(event: KeyboardEvent): void {
            if (event.key !== 'Escape') {
                return;
            }

            const target = event.target as Element | null;

            if (target?.closest('.select-trigger[aria-expanded="true"]')) {
                return;
            }

            setOpen(false);
            triggerRef.current?.focus();
        }

        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    function close(): void {
        setOpen(false);
        triggerRef.current?.focus();
    }

    return (
        <div ref={rootRef} className={cn('relative shrink-0', className)}>
            <button
                ref={triggerRef}
                type="button"
                onClick={() => setOpen((current) => !current)}
                aria-expanded={open}
                aria-haspopup="dialog"
                aria-controls={open ? panelId : undefined}
                className={cn(
                    'btn btn-outline h-11 gap-1.5 px-3 text-[13px] shadow-card sm:h-9',
                    isActive && 'border-brand/40 bg-brand-soft/60 text-brand hover:bg-brand-soft',
                )}
            >
                <Funnel size={15} weight={isActive ? 'fill' : 'bold'} aria-hidden="true" />
                Filters
                {isActive ? (
                    <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1.5 text-[11px] leading-none font-semibold text-brand-ink tabular-nums">
                        {activeCount}
                        <span className="sr-only"> applied</span>
                    </span>
                ) : null}
                <CaretDown
                    size={12}
                    weight="bold"
                    aria-hidden="true"
                    className={cn(
                        'text-ink-soft transition-transform duration-150',
                        open && 'rotate-180',
                        isActive && 'text-brand/70',
                    )}
                />
            </button>

            {open ? (
                <div
                    ref={panelRef}
                    id={panelId}
                    role="dialog"
                    aria-labelledby={titleId}
                    tabIndex={-1}
                    className={cn(
                        'absolute top-full z-40 mt-2 w-[min(calc(100vw_-_2rem),380px)] overflow-hidden rounded-2xl border border-line bg-surface shadow-float outline-none animate-[select-in_140ms_cubic-bezier(0.2,0,0,1)]',
                        align === 'end' ? 'left-0 sm:left-auto sm:right-0' : 'left-0',
                    )}
                >
                    <div className="flex items-start justify-between gap-3 border-b border-line px-4 py-3">
                        <div className="min-w-0">
                            <h2 id={titleId} className="text-[13px] font-semibold tracking-[-0.01em] text-ink">
                                Filters
                            </h2>
                            <p className="meta mt-0.5">
                                {isActive
                                    ? `${activeCount} ${activeCount === 1 ? 'filter' : 'filters'} applied`
                                    : 'Changes apply instantly'}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={close}
                            aria-label="Close filters"
                            className="inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-ink-soft transition hover:bg-surface-sunken hover:text-ink"
                        >
                            <X size={14} weight="bold" aria-hidden="true" />
                        </button>
                    </div>

                    <div className="grid max-h-[min(65dvh,420px)] gap-3 overflow-y-auto overscroll-contain p-4">
                        {children}
                    </div>

                    <div className="flex items-center justify-between gap-3 border-t border-line bg-surface-sunken/60 px-4 py-3">
                        <button
                            type="button"
                            onClick={onReset}
                            disabled={!isActive}
                            className="btn btn-quiet btn-sm px-2 disabled:opacity-40"
                        >
                            Clear all
                        </button>
                        <button type="button" onClick={close} className="btn btn-primary btn-sm">
                            Done
                        </button>
                    </div>
                </div>
            ) : null}
        </div>
    );
}
