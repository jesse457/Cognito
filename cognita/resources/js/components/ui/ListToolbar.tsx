import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import SearchInput from './SearchInput';

/**
 * The standard search and filter toolbar for list pages.
 *
 * Search fills the available width and the filters sit beside it, wrapping
 * to the next line only when there is not enough room. Every list page uses
 * this toolbar so search behaves and looks the same everywhere.
 *
 * @param props - Search state, optional filters, and optional trailing actions.
 * @param props.value - The current search text.
 * @param props.onChange - Called with the new search text when the input changes.
 * @param props.onClear - Called when the clear button is pressed. Clears the input through onChange when omitted.
 * @param props.placeholder - The placeholder text shown in the search field.
 * @param props.ariaLabel - The accessible label for the search field.
 * @param props.filters - Filter controls shown beside the search field.
 * @param props.actions - Optional actions shown after the filters.
 * @param props.className - Optional extra classes for the toolbar.
 * @returns The search and filter toolbar.
 */
export default function ListToolbar({
    value,
    onChange,
    onClear,
    placeholder,
    ariaLabel,
    filters,
    actions,
    className,
}: {
    value: string;
    onChange: (value: string) => void;
    onClear?: () => void;
    placeholder?: string;
    ariaLabel?: string;
    filters?: ReactNode;
    actions?: ReactNode;
    className?: string;
}) {
    return (
        <div
            role="search"
            aria-label={ariaLabel ?? 'Search this list'}
            className={cn('flex flex-wrap items-center gap-2.5', className)}
        >
            <SearchInput
                className="min-w-[180px] flex-1"
                value={value}
                onChange={onChange}
                onClear={onClear}
                placeholder={placeholder}
                ariaLabel={ariaLabel}
            />

            {filters !== undefined || actions !== undefined ? (
                <div className="flex shrink-0 flex-wrap items-center gap-2">
                    {filters}
                    {actions}
                </div>
            ) : null}
        </div>
    );
}
