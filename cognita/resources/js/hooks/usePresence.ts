import { useCallback, useEffect, useRef, useState } from 'react';
import { PRESENCE_STALE_MS, type CallRole, type PresenceFrame } from '@/realtime';

const TICK_MS = 250;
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
 */
export interface UsePresenceOptions {
    active: boolean;
    identity: string | null;
    name: string;
    role: CallRole;
    send: (frame: PresenceFrame) => void;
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

/**
 * Publishes and receives presence frames for cursors and raised hands.
 *
 * A frame is published every 250 ms while active. Frames received from other
 * participants are removed after PRESENCE_STALE_MS without an update.
 * Presence frames are not stored.
 *
 * @param options - The presence options.
 * @returns The local frame, frames from other participants, and presence actions.
 */
export function usePresence(options: UsePresenceOptions): PresenceApi {
    const { active, identity, name, role } = options;
    const send = useRef(options.send);
    send.current = options.send;

    const mine = useRef<PresenceFrame | null>(null);
    const [frames, setFrames] = useState<PresenceFrame[]>([]);
    const [now, setNow] = useState(() => Date.now());

    const publish = useCallback((patch: Partial<PresenceFrame>) => {
        const current = mine.current;

        if (current === null) {
            return;
        }

        const next: PresenceFrame = { ...current, ...patch, ts: Date.now() };
        mine.current = next;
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

    // Create the local frame and publish it regularly while the call is active.
    useEffect(() => {
        if (!active || identity === null) {
            mine.current = null;

            return;
        }

        mine.current = {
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
        publish({});

        const timer = window.setInterval(
            () => publish({ hidden: typeof document !== 'undefined' && document.hidden }),
            TICK_MS,
        );

        return () => window.clearInterval(timer);
    }, [active, identity, name, role, publish]);

    // Remove stale frames and update the time used for staleness checks.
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
