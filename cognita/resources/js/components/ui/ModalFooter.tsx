import type { ReactNode } from 'react';
import Button from '@/components/ui/Button';

/**
 * The footer row of a form in a modal.
 *
 * The footer shows a Cancel button and a submit button. A top border
 * separates the footer from the form body.
 *
 * @param props - Footer buttons and busy state.
 * @param props.onCancel - Called when the Cancel button is clicked.
 * @param props.submitLabel - The label of the submit button.
 * @param props.busyLabel - The submit button label shown while the form is sending.
 * @param props.busy - Whether the form is sending. The busy label and loading state are shown when true.
 * @param props.icon - Optional icon shown in the submit button.
 * @returns The modal footer row.
 */
export default function ModalFooter({
    onCancel,
    submitLabel,
    busyLabel,
    busy = false,
    icon,
}: {
    onCancel: () => void;
    submitLabel: string;
    busyLabel?: string;
    busy?: boolean;
    icon?: ReactNode;
}) {
    return (
        <div className="flex justify-end gap-2 border-t border-line pt-4">
            <Button variant="quiet" onClick={onCancel}>
                Cancel
            </Button>
            <Button type="submit" variant="primary" loading={busy}>
                {busy && busyLabel ? busyLabel : submitLabel}
                {icon}
            </Button>
        </div>
    );
}
