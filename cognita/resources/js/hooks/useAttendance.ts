import { useCallback, useEffect, useMemo, useRef } from 'react';
import { leaveAttendance, pingAttendance } from '@/lib/api';
import type { AttendanceSession } from '@/realtime';

const PING_MS = 60_000;

/**
 * Attendance reporting for a student call.
 *
 * A ping is sent every minute while the session is active. A pagehide event
 * ends the attendance session.
 *
 * @property start - Starts reporting for an attendance session.
 * @property stop - Stops reporting and ends the current attendance session.
 */
export interface AttendanceApi {
    start: (session: AttendanceSession) => void;
    stop: () => void;
}

/**
 * Returns functions to start and stop attendance reporting.
 *
 * @returns Functions to start and stop attendance reporting for this component.
 */
export function useAttendance(): AttendanceApi {
    const session = useRef<AttendanceSession | null>(null);
    const timer = useRef<number | null>(null);

    const stop = useCallback(() => {
        if (timer.current !== null) {
            window.clearInterval(timer.current);
            timer.current = null;
        }

        const current = session.current;
        session.current = null;

        if (current !== null) {
            leaveAttendance(current);
        }
    }, []);

    const start = useCallback(
        (next: AttendanceSession) => {
            // Ignore repeated calls with the same attendance session. The
            // room heartbeat can send the same session more than once.
            if (session.current?.id === next.id) {
                return;
            }

            stop();
            session.current = next;
            timer.current = window.setInterval(() => {
                if (session.current !== null) {
                    pingAttendance(session.current);
                }
            }, PING_MS);
        },
        [stop],
    );

    useEffect(() => {
        window.addEventListener('pagehide', stop);

        return () => {
            window.removeEventListener('pagehide', stop);
            stop();
        };
    }, [stop]);

    return useMemo(() => ({ start, stop }), [start, stop]);
}
