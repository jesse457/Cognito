import { useEffect, useState } from 'react';
import Button from '@/components/ui/Button';
import Modal from '@/components/ui/Modal';

/**
 * A confirmation request rendered with the base modal.
 *
 * @property title - Question shown as the dialog headline.
 * @property description - Optional sentence explaining the action.
 * @property confirmLabel - Label for the confirm button. Defaults to "Confirm".
 * @property tone - "danger" styles the confirm button as destructive.
 * @property onConfirm - Runs after the user confirms.
 */
export interface ConfirmRequest {
    title: string;
    description?: string;
    confirmLabel?: string;
    tone?: 'danger' | 'default';
    onConfirm: () => void;
}

/**
 * Shows a ConfirmRequest using the shared modal UI.
 *
 * The closing animation keeps the last request visible while the dialog
 * fades out.
 *
 * @param props - The active request (or null) and the close callback.
 * @param props.request - Confirmation to show, or null when none is pending.
 * @param props.onClose - Called after the dialog closes, whatever the answer.
 * @returns The confirmation modal.
 */
export default function ConfirmDialog({
    request,
    onClose,
}: {
    request: ConfirmRequest | null;
    onClose: () => void;
}) {
    const [shown, setShown] = useState<ConfirmRequest | null>(request);

    useEffect(() => {
        if (request !== null) {
            setShown(request);
        }
    }, [request]);

    function finish(confirmed: boolean): void {
        if (confirmed && shown !== null) {
            shown.onConfirm();
        }

        onClose();
    }

    return (
        <Modal
            open={request !== null}
            title={shown?.title ?? 'Confirm'}
            description={shown?.description}
            onClose={() => finish(false)}
            size="sm"
            footer={
                <div className="flex justify-end gap-2">
                    <Button
                        variant="outline"
                        data-autofocus={shown?.tone === 'danger' ? true : undefined}
                        onClick={() => finish(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        variant={shown?.tone === 'danger' ? 'danger' : 'primary'}
                        data-autofocus={shown?.tone !== 'danger' ? true : undefined}
                        onClick={() => finish(true)}
                    >
                        {shown?.confirmLabel ?? 'Confirm'}
                    </Button>
                </div>
            }
        >
            {null}
        </Modal>
    );
}
