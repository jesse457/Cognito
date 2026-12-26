import { useCallback, useEffect, useRef, useState } from 'react';
import { PRESENCE_STALE_MS, type CallRole, type PresenceFrame } from '@/realtime';

const KEEPALIVE_MS = 12_000;
const CURSOR_THROTTLE_MS = 100;
const SWEEP_MS = 1_000;

/**
 * Options for usePresence.
 *
 * @property active - Whether presence frames should be published. Set this
 *   only while the call is connected.
 * @property identity - The local participant identity, or null before joining.
 * @property name - The local participant display name.
 * @property role - The local participant role.
 * @property send - Sends a presence frame to other participants.
 * @property canPublishCursor - Whether cursor movement should be broadcast.
 *   Passive viewers do not need to send cursor frames.
 */
export interface UsePresenceOptions {
    active: boolean;
    identity: string | null;
    name: string;
    role: CallRole;
    send: (frame: PresenceFrame) => void;
    canPublishCursor?: boolean;
}

/**
 * Presence state and actions for the local participant.
 *
 * @property mine - The latest presence frame for the local participant, or
 *   null when presence is not active.
 * @property frames - The latest presence frame from each other participant.
 *   Stale frames are removed.
 * @property now - Current time in milliseconds, updated once per second for
 *   staleness checks.
 * @property update - Updates fields in the local presence frame and sends it.
 * @property raiseHand - Sets the raised-hand state in the local presence frame.
 * @property accept - Stores a presence frame received from another participant.
 */
export interface PresenceApi {
    mine: PresenceFrame | null;
    frames: PresenceFrame[];
    now: number;
    update: (patch: Partial<PresenceFrame>) => void;
    raiseHand: (raised: boolean) => void;
    accept: (frame: PresenceFrame) => void;
}

function sameValue(left: unknown, right: unknown): boolean {
    if (Array.isArray(left) && Array.isArray(right)) {
        return left.length === right.length && left.every((value, index) => value === right[index]);
    }

    return left === right;
}

/**
 * Publishes and receives presence frames for cursors and raised hands.
 *
 * Frames are sent when presence state changes, with cursor updates throttled
 * to 10 per second and a low-frequency keepalive while the tab is visible.
 * Frames received from other participants are removed after
 * PRESENCE_STALE_MS without an update. Presence frames are not stored.
 *
 * @param options - The presence options.
 * @returns The local frame, frames from other participants, and presence actions.
 */
export function usePresence(options: UsePresenceOptions): PresenceApi {
    const { active, identity, name, role } = options;
    const send = useRef(options.send);
    send.current = options.send;
    const canPublishCursor = useRef(options.canPublishCursor ?? true);
    canPublishCursor.current = options.canPublishCursor ?? true;

    const mine = useRef<PresenceFrame | null>(null);
    const cursorTimer = useRef<number | null>(null);
    const [frames, setFrames] = useState<PresenceFrame[]>([]);
    const [now, setNow] = useState(() => Date.now());

    const publish = useCallback((patch: Partial<PresenceFrame>) => {
        const current = mine.current;

        if (current === null) {
            return;
        }

        const keys = Object.keys(patch) as Array<keyof PresenceFrame>;

        if (keys.length === 0) {
            return;
        }

        const next: PresenceFrame = { ...current, ...patch, ts: Date.now() };

        if (patch.cursor !== undefined && keys.length === 1) {
            if (!canPublishCursor.current || sameValue(current.cursor, patch.cursor)) {
                return;
            }

            mine.current = next;

            if (cursorTimer.current === null) {
                cursorTimer.current = window.setTimeout(() => {
                    cursorTimer.current = null;
                    const latest = mine.current;

                    if (latest !== null && !(typeof document !== 'undefined' && document.hidden)) {
                        send.current(latest);
                    }
                }, CURSOR_THROTTLE_MS);
            }

            return;
        }

        const changed = keys.some((key) => !sameValue(current[key], patch[key]));

        mine.current = next;

        if (!changed) {
            return;
        }

        if (patch.hidden === true && cursorTimer.current !== null) {
            window.clearTimeout(cursorTimer.current);
            cursorTimer.current = null;
        }

        send.current(next);
    }, []);

    const accept = useCallback((frame: PresenceFrame) => {
        setFrames((previous) => {
            const exists = previous.some((item) => item.identity === frame.identity);

            return exists
                ? previous.map((item) => (item.identity === frame.identity ? frame : item))
                : [...previous, frame];
        });
    }, []);

    const raiseHand = useCallback(
        (raised: boolean) => {
            publish({ handRaised: raised });
        },
        [publish],
    );

    useEffect(() => {
        if (!active || identity === null) {
            mine.current = null;
            if (cursorTimer.current !== null) {
                window.clearTimeout(cursorTimer.current);
                cursorTimer.current = null;
            }

            return;
        }

        const initial: PresenceFrame = {
            type: 'presence',
            identity,
            name,
            role,
            surface: 'canvas',
            page: 1,
            tool: 'pen',
            cursor: null,
            boardOpen: false,
            hidden: typeof document !== 'undefined' && document.hidden,
            handRaised: false,
            ts: Date.now(),
        };
        mine.current = initial;
        send.current(initial);

        const timer = window.setInterval(() => {
            if (typeof document !== 'undefined' && document.hidden) {
                return;
            }

            const current = mine.current;

            if (current === null) {
                return;
            }

            const next: PresenceFrame = { ...current, ts: Date.now() };
            mine.current = next;
            send.current(next);
        }, KEEPALIVE_MS);

        return () => {
            window.clearInterval(timer);
            if (cursorTimer.current !== null) {
                window.clearTimeout(cursorTimer.current);
                cursorTimer.current = null;
            }
        };
    }, [active, identity, name, role]);

    useEffect(() => {
        const timer = window.setInterval(() => {
            const stamp = Date.now();

            setNow(stamp);
            setFrames((previous) => {
                const fresh = previous.filter((frame) => stamp - frame.ts < PRESENCE_STALE_MS);

                return fresh.length === previous.length ? previous : fresh;
            });
        }, SWEEP_MS);

        return () => window.clearInterval(timer);
    }, []);

    return { mine: mine.current, frames, now, update: publish, raiseHand, accept };
}
