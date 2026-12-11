import { useEffect, useRef } from 'react';
import { confirmAction } from '@/lib/alerts';

/**
 * A confirmation request rendered as a SweetAlert2 dialog.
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
 * Shows a ConfirmRequest as a SweetAlert2 dialog and reports the outcome
 * through the request callbacks.
 *
 * @param props - The active request (or null) and the close callback.
 * @param props.request - Confirmation to show, or null when none is pending.
 * @param props.onClose - Called after the dialog closes, whatever the answer.
 * @returns Nothing. The dialog is rendered by SweetAlert2 outside React.
 */
export default function ConfirmDialog({
    request,
    onClose,
}: {
    request: ConfirmRequest | null;
    onClose: () => void;
}) {
    const handled = useRef<ConfirmRequest | null>(null);

    useEffect(() => {
        if (request === null || handled.current === request) {
            return;
        }

        handled.current = request;

        void confirmAction({
            title: request.title,
            text: request.description,
            confirmLabel: request.confirmLabel ?? 'Confirm',
            cancelLabel: 'Cancel',
            danger: request.tone === 'danger',
        }).then((confirmed) => {
            if (confirmed) {
                request.onConfirm();
            }

            onClose();
        });
    }, [request, onClose]);

    return null;
}
