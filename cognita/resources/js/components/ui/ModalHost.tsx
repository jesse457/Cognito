import { useEffect, useState } from 'react';
import Button from '@/components/ui/Button';
import Modal from '@/components/ui/Modal';
import {
    settleConfirmModal,
    subscribeConfirmModal,
    type ConfirmModalState,
} from '@/lib/confirm-modal';

/**
 * Hosts global promise-based confirmations in the shared modal.
 *
 * The last confirmation stays mounted during the closing transition so its
 * content does not disappear before the dialog animates away.
 *
 * @returns The shared confirmation modal.
 */
export default function ModalHost() {
    const [request, setRequest] = useState<ConfirmModalState | null>(null);
    const [shown, setShown] = useState<ConfirmModalState | null>(null);

    useEffect(() => {
        return subscribeConfirmModal((state) => {
            setRequest(state);

            if (state !== null) {
                setShown(state);
            }
        });
    }, []);

    function finish(confirmed: boolean): void {
        if (shown === null) {
            return;
        }

        settleConfirmModal(shown.id, confirmed);
    }

    const danger = shown?.danger === true;

    return (
        <Modal
            open={request !== null}
            title={shown?.title ?? 'Confirm'}
            description={shown?.text}
            onClose={() => finish(false)}
            size="sm"
            footer={
                <div className="flex justify-end gap-2">
                    <Button
                        variant="outline"
                        data-autofocus={danger ? true : undefined}
                        onClick={() => finish(false)}
                    >
                        {shown?.cancelLabel ?? 'Cancel'}
                    </Button>
                    <Button
                        variant={danger ? 'danger' : 'primary'}
                        data-autofocus={!danger ? true : undefined}
                        onClick={() => finish(true)}
                    >
                        {shown?.confirmLabel ?? 'Yes'}
                    </Button>
                </div>
            }
        >
            {null}
        </Modal>
    );
}
