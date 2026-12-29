/** Options for a promise-based confirmation modal. */
export interface ConfirmModalOptions {
    title: string;
    text?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    danger?: boolean;
}

interface PendingConfirm extends ConfirmModalOptions {
    id: number;
    resolve: (confirmed: boolean) => void;
}

/** Snapshot exposed to the shared modal host. */
export type ConfirmModalState = Omit<PendingConfirm, 'resolve'>;

type Listener = (state: ConfirmModalState | null) => void;

let current: PendingConfirm | null = null;
let nextId = 1;
const listeners = new Set<Listener>();

function snapshot(): ConfirmModalState | null {
    if (current === null) {
        return null;
    }

    const { resolve: _resolve, ...state } = current;

    return state;
}

function emit(): void {
    const state = snapshot();

    for (const listener of listeners) {
        listener(state);
    }
}

/**
 * Registers a listener for the active global confirmation.
 *
 * @param listener - Called immediately with the current confirmation and on every change.
 * @returns Cleanup function that removes the listener.
 */
export function subscribeConfirmModal(listener: Listener): () => void {
    listeners.add(listener);
    listener(snapshot());

    return () => listeners.delete(listener);
}

/**
 * Opens a confirmation dialog through the shared modal host.
 *
 * A newer request settles an older pending request as cancelled.
 *
 * @param options - Dialog title, supporting text and button labels.
 * @returns Promise resolving to true when the user confirms.
 */
export function openConfirmModal(options: ConfirmModalOptions): Promise<boolean> {
    return new Promise((resolve) => {
        if (current !== null) {
            current.resolve(false);
        }

        current = {
            ...options,
            id: nextId++,
            resolve,
        };

        emit();
    });
}

/**
 * Settles the active confirmation if it still matches the supplied id.
 *
 * @param id - Identifier of the confirmation that was answered.
 * @param confirmed - Whether the user confirmed the action.
 */
export function settleConfirmModal(id: number, confirmed: boolean): void {
    if (current?.id !== id) {
        return;
    }

    const pending = current;
    current = null;
    pending.resolve(confirmed);
    emit();
}
