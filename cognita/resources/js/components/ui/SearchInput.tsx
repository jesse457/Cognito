import { MagnifyingGlass, X } from '@phosphor-icons/react';
import { useId, useRef } from 'react';
import type { KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';

/**
 * A search input with a search icon and a clear action.
 *
 * An optional label is shown above the input. When the input has text, a
 * clear button is shown at the trailing edge.
 *
 * @param props - Search value, change callback, and labels.
 * @param props.value - The current search text.
 * @param props.onChange - Called with the new search text when the input changes.
 * @param props.onClear - Called when the clear button is pressed. Clears the input through onChange when omitted.
 * @param props.label - Optional label shown above the input.
 * @param props.placeholder - The placeholder text shown in the input when it is empty.
 * @param props.ariaLabel - The accessible label for the input. The label or placeholder is used when omitted.
 * @param props.className - Optional extra classes for the wrapper element.
 * @param props.inputClassName - Optional extra classes for the input element.
 * @returns The search input element.
 */
export default function SearchInput({
    value,
    onChange,
    onClear,
    label,
    placeholder,
    ariaLabel,
    className,
    inputClassName,
}: {
    value: string;
    onChange: (value: string) => void;
    onClear?: () => void;
    label?: string;
    placeholder?: string;
    ariaLabel?: string;
    className?: string;
    inputClassName?: string;
}) {
    const generated = useId();
    const inputId = `${generated}-search`;
    const inputRef = useRef<HTMLInputElement>(null);

    function clear(): void {
        if (onClear !== undefined) {
            onClear();
        } else {
            onChange('');
        }

        inputRef.current?.focus();
    }

    function onKeyDown(event: KeyboardEvent<HTMLInputElement>): void {
        if (event.key !== 'Escape' || value === '') {
            return;
        }

        event.preventDefault();
        clear();
    }

    return (
        <div className={cn('block', className)}>
            {label ? (
                <label htmlFor={inputId} className="label">
                    {label}
                </label>
            ) : null}
            <span className="relative block">
                <MagnifyingGlass
                    size={16}
                    className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-ink-soft"
                    aria-hidden="true"
                />
                <input
                    ref={inputRef}
                    id={inputId}
                    type="search"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    onKeyDown={onKeyDown}
                    enterKeyHint="search"
                    autoComplete="off"
                    spellCheck={false}
                    className={cn(
                        'input h-11 appearance-none py-0 pr-10 pl-10 shadow-card transition hover:border-line-strong [&::-webkit-search-cancel-button]:hidden [&::-webkit-search-decoration]:hidden sm:h-9',
                        inputClassName,
                    )}
                    placeholder={placeholder}
                    aria-label={label === undefined ? (ariaLabel ?? placeholder) : undefined}
                />
                {value !== '' ? (
                    <button
                        type="button"
                        onMouseDown={(event) => event.preventDefault()}
                        onClick={clear}
                        aria-label="Clear search"
                        title="Clear search"
                        className="absolute top-1/2 right-1.5 inline-flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-ink-soft transition hover:bg-surface-sunken hover:text-ink"
                    >
                        <X size={13} weight="bold" aria-hidden="true" />
                    </button>
                ) : null}
            </span>
        </div>
    );
}
