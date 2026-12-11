import { useCallback, useEffect, useMemo, useRef } from 'react';
import { ApiError, patchJson } from '@/lib/http';
import type { BoardState, BoardSurface } from '@/types';

const DEBOUNCE_MS = 600;

/**
 * Board fields that can be saved to the server.
 *
 * Strokes are not included. Strokes are sent over the realtime channel and
 * are not stored by this hook.
 *
 * @property surface - The board surface to save.
 * @property page - The board page to save.
 * @property pages - The total number of board pages to save.
 */
export interface BoardPatch {
    surface?: BoardSurface;
    page?: number;
    pages?: number;
}

/**
 * Options for saving a board patch.
 *
 * @property immediate - When true, sends the patch immediately instead of
 *   waiting for the debounce delay.
 */
export interface SaveOptions {
    immediate?: boolean;
}

/**
 * Board save functions.
 *
 * @property save - Queues a board patch to save.
 * @property drop - Discards queued patches and any pending save timer.
 */
export interface BoardSync {
    save: (patch: BoardPatch, options?: SaveOptions) => void;
    drop: () => void;
}

/**
 * Saves board settings to the server.
 *
 * Patches are debounced unless immediate is set. Only one request is sent at
 * a time. Strokes are not saved by this hook.
 *
 * @param url - The URL for board patch requests.
 * @param onError - Called with the error message for a failed save that
 *   returned a client error status.
 * @param onSaved - Called with the board state returned by the server. The
 *   returned state can include a room opened while the save was in progress.
 * @returns Functions to save and discard board patches.
 */
export function useBoardSync(
    url: string,
    onError: (message: string) => void,
    onSaved?: (state: BoardState) => void,
): BoardSync {
    const queued = useRef<BoardPatch>({});
    const timer = useRef<number | null>(null);
    const inFlight = useRef(false);
    /** Incremented for each edit so a response to an older save is ignored. */
    const revision = useRef(0);
    const flushRef = useRef<() => void>(() => undefined);
    const handleError = useRef(onError);
    handleError.current = onError;
    const handleSaved = useRef(onSaved);
    handleSaved.current = onSaved;

    const flush = useCallback(() => {
        if (timer.current !== null) {
            window.clearTimeout(timer.current);
            timer.current = null;
        }

        // Send one request at a time so the server receives surface and page
        // changes in the order they were made.
        if (inFlight.current) {
            return;
        }

        const patch = queued.current;
        queued.current = {};

        if (Object.keys(patch).length === 0) {
            return;
        }

        const sentAt = revision.current;
        inFlight.current = true;

        void patchJson<BoardState>(url, patch)
            .then((state) => {
                // Ignore this response when a newer edit has been queued.
                // The response to the newer save contains the final values.
                if (revision.current === sentAt) {
                    handleSaved.current?.(state);
                }
            })
            .catch((error: unknown) => {
                if (error instanceof ApiError && error.status < 500) {
                    handleError.current(error.message);
                }
                // Ignore network failures here. The next edit sends the patch again.
            })
            .finally(() => {
                inFlight.current = false;

                if (Object.keys(queued.current).length > 0) {
                    flushRef.current();
                }
            });
    }, [url]);

    flushRef.current = flush;

    const save = useCallback(
        (patch: BoardPatch, options: SaveOptions = {}) => {
            revision.current += 1;
            queued.current = { ...queued.current, ...patch };

            if (options.immediate === true) {
                flush();

                return;
            }

            // A request is already in progress. It sends queued patches when
            // it finishes.
            if (inFlight.current) {
                return;
            }

            if (timer.current !== null) {
                window.clearTimeout(timer.current);
            }

            timer.current = window.setTimeout(flush, DEBOUNCE_MS);
        },
        [flush],
    );

    const drop = useCallback(() => {
        revision.current += 1;
        queued.current = {};

        if (timer.current !== null) {
            window.clearTimeout(timer.current);
            timer.current = null;
        }
    }, []);

    useEffect(() => drop, [drop]);

    return useMemo(() => ({ save, drop }), [save, drop]);
}
