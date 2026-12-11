/**
 * A chip that shows that a room is open.
 *
 * @param props - The chip label.
 * @param props.label - The text shown in the chip. Defaults to "Live".
 * @returns The live chip element.
 */
export default function LiveChip({ label = 'Live' }: { label?: string }) {
    return (
        <span className="chip chip-live shrink-0">
            <span className="live-dot" aria-hidden="true" />
            {label}
        </span>
    );
}
