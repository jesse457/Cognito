import { MagnifyingGlass } from '@phosphor-icons/react';

/**
 * A search input with a search icon.
 *
 * An optional label is shown above the input.
 *
 * @param props - Search value, change callback, and labels.
 * @param props.value - The current search text.
 * @param props.onChange - Called with the new search text when the input changes.
 * @param props.label - Optional label shown above the input.
 * @param props.placeholder - The placeholder text shown in the input when it is empty.
 * @param props.ariaLabel - The accessible label for the input. The label or placeholder is used when omitted.
 * @param props.className - Optional extra classes for the wrapper element.
 * @returns The search input element.
 */
export default function SearchInput({
    value,
    onChange,
    label,
    placeholder,
    ariaLabel,
    className,
}: {
    value: string;
    onChange: (value: string) => void;
    label?: string;
    placeholder?: string;
    ariaLabel?: string;
    className?: string;
}) {
    return (
        <label className={className}>
            {label ? <span className="label">{label}</span> : null}
            <span className="relative block">
                <MagnifyingGlass
                    size={16}
                    className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-ink-soft"
                    aria-hidden="true"
                />
                <input
                    type="search"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    className="input pl-10"
                    placeholder={placeholder}
                    aria-label={ariaLabel ?? label ?? placeholder}
                />
            </span>
        </label>
    );
}
