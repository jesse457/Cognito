import { X } from '@phosphor-icons/react';
import { cn } from '@/lib/utils';

/**
 * One applied filter shown as a removable chip above a list or table.
 *
 * @property id - A stable key for the indicator.
 * @property label - The filter name, such as "Class" or "Status".
 * @property value - The selected value shown after the label.
 * @property onRemove - Clears this individual filter.
 */
export interface FilterIndicator {
    id: string;
    label: string;
    value: string;
    onRemove: () => void;
}

/**
 * Active filter chips for a list or table.
 *
 * Each applied filter is a compact chip with the filter name, its selected
 * value, and a remove button. An optional Clear all action sits at the end of
 * the row. The row is only shown while at least one filter is active.
 *
 * @param props.indicators - The active filters to show.
 * @param props.onClearAll - Clears every active filter. The action is omitted when absent.
 * @param props.className - Optional extra classes for the wrapper.
 * @returns The chip row, or null when no filters are active.
 */
export default function FilterIndicators({
    indicators,
    onClearAll,
    className,
}: {
    indicators: FilterIndicator[];
    onClearAll?: () => void;
    className?: string;
}) {
    if (indicators.length === 0) {
        return null;
    }

    return (
        <div
            role="group"
            aria-label="Active filters"
            className={cn('flex flex-wrap items-center gap-2', className)}
        >
            {indicators.map((indicator) => (
                <span
                    key={indicator.id}
                    className="inline-flex h-8 max-w-full items-center gap-0.5 rounded-lg border border-line bg-surface pr-1 pl-2.5 text-[12px] shadow-card"
                >
                    <span className="flex min-w-0 items-center gap-1">
                        <span className="shrink-0 text-ink-muted">{indicator.label}:</span>
                        <span className="truncate font-medium text-ink">{indicator.value}</span>
                    </span>
                    <button
                        type="button"
                        onClick={indicator.onRemove}
                        aria-label={`Remove ${indicator.label} filter`}
                        title={`Remove ${indicator.label} filter`}
                        className="inline-flex size-6 shrink-0 items-center justify-center rounded-md text-ink-soft transition hover:bg-surface-sunken hover:text-ink"
                    >
                        <X size={12} weight="bold" aria-hidden="true" />
                    </button>
                </span>
            ))}
            {onClearAll ? (
                <button
                    type="button"
                    onClick={onClearAll}
                    className="inline-flex h-8 items-center rounded-lg px-2 text-[12px] font-medium text-ink-muted transition hover:bg-surface-sunken hover:text-ink"
                >
                    Clear all
                </button>
            ) : null}
        </div>
    );
}
