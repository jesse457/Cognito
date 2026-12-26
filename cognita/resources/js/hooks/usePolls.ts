import { useCallback, useEffect, useRef, useState } from 'react';
import { postJson, requestData } from '@/lib/http';
import { routes } from '@/lib/routes';
import type { CreatePollInput, PollView } from '@/types';

const FAST_REFRESH_MS = 3_000;
const SLOW_REFRESH_MS = 10_000;

/**
 * Poll state and actions for a call.
 *
 * @property polls - All polls returned by the server, newest first as stored.
 * @property active - The currently open poll, or null when no poll is open.
 * @property refresh - Reloads polls from the server. Clears polls when inactive.
 * @property create - Creates a poll and reloads the poll list.
 * @property respond - Sends a response to a poll and applies the returned poll.
 * @property close - Closes a poll and applies the returned poll.
 */
export interface PollApi {
    polls: PollView[];
    active: PollView | null;
    refresh: () => Promise<void>;
    create: (input: CreatePollInput) => Promise<PollView>;
    respond: (pollId: number, response: { option_id?: number; body?: string }) => Promise<PollView>;
    close: (pollId: number) => Promise<PollView>;
}

/**
 * Loads and updates polls for a call from the server.
 *
 * Polls refresh quickly while a poll is open or the polls panel is visible,
 * and use a slow background refresh otherwise. Polling pauses while the tab
 * is hidden and resumes when it becomes visible again.
 *
 * @param classroomId - The classroom identifier used in poll request URLs.
 * @param active - Whether polls should be loaded. When false, the poll list is cleared.
 * @param panelOpen - Whether the polls panel is currently open.
 * @returns The poll list and poll actions.
 */
export function usePolls(classroomId: number, active: boolean, panelOpen = false): PollApi {
    const [polls, setPolls] = useState<PollView[]>([]);
    const hasOpenPoll = useRef(false);

    const store = useCallback((next: PollView[]): void => {
        hasOpenPoll.current = next.some((poll) => poll.is_open);
        setPolls(next);
    }, []);

    const apply = useCallback((poll: PollView): void => {
        setPolls((current) => {
            const exists = current.some((item) => item.id === poll.id);
            const next = exists
                ? current.map((item) => (item.id === poll.id ? poll : item))
                : [poll, ...current];

            hasOpenPoll.current = next.some((item) => item.is_open);

            return next;
        });
    }, []);

    const refresh = useCallback(async (): Promise<void> => {
        if (!active) {
            store([]);

            return;
        }

        try {
            const data = await requestData<{ polls: PollView[] }>(routes.callPolls(classroomId));
            store(data.polls);
        } catch {
            /* Keep the current polls. The next refresh tries again. */
        }
    }, [active, classroomId, store]);

    useEffect(() => {
        if (!active) {
            store([]);

            return;
        }

        let cancelled = false;
        let timer: number | null = null;

        const schedule = (): void => {
            if (cancelled) {
                return;
            }

            if (timer !== null) {
                window.clearTimeout(timer);
            }

            const delay = panelOpen || hasOpenPoll.current ? FAST_REFRESH_MS : SLOW_REFRESH_MS;
            timer = window.setTimeout(() => {
                timer = null;
                void load();
            }, delay);
        };

        async function load(): Promise<void> {
            if (cancelled || document.hidden) {
                return;
            }

            try {
                const data = await requestData<{ polls: PollView[] }>(routes.callPolls(classroomId));

                if (!cancelled) {
                    store(data.polls);
                }
            } catch {
                /* Keep the last loaded poll list. */
            } finally {
                schedule();
            }
        }

        const wake = (): void => {
            if (!document.hidden) {
                if (timer !== null) {
                    window.clearTimeout(timer);
                    timer = null;
                }
                void load();
            }
        };

        void load();
        document.addEventListener('visibilitychange', wake);

        return () => {
            cancelled = true;
            if (timer !== null) {
                window.clearTimeout(timer);
            }
            document.removeEventListener('visibilitychange', wake);
        };
    }, [active, classroomId, panelOpen, store]);

    const create = useCallback(
        async (input: CreatePollInput): Promise<PollView> => {
            const poll = await postJson<PollView>(routes.callPolls(classroomId), input);

            await refresh();

            return poll;
        },
        [classroomId, refresh],
    );

    const respond = useCallback(
        async (pollId: number, response: { option_id?: number; body?: string }): Promise<PollView> => {
            const poll = await postJson<PollView>(routes.callPollRespond(classroomId, pollId), response);

            apply(poll);

            return poll;
        },
        [apply, classroomId],
    );

    const close = useCallback(
        async (pollId: number): Promise<PollView> => {
            const poll = await postJson<PollView>(routes.callPollClose(classroomId, pollId), {});

            apply(poll);

            return poll;
        },
        [apply, classroomId],
    );

    return {
        polls,
        active: polls.find((poll) => poll.is_open) ?? null,
        refresh,
        create,
        respond,
        close,
    };
}
