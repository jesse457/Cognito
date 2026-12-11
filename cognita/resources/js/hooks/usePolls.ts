import { useCallback, useEffect, useState } from 'react';
import { postJson, requestData } from '@/lib/http';
import { routes } from '@/lib/routes';
import type { CreatePollInput, PollView } from '@/types';

const REFRESH_MS = 3_000;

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
 * Polls refresh every three seconds while the call is active and the tab is
 * visible.
 *
 * @param classroomId - The classroom identifier used in poll request URLs.
 * @param active - Whether polls should be loaded. When false, the poll list is cleared.
 * @returns The poll list and poll actions.
 */
export function usePolls(classroomId: number, active: boolean): PollApi {
    const [polls, setPolls] = useState<PollView[]>([]);

    const apply = useCallback((poll: PollView): void => {
        setPolls((current) => {
            const exists = current.some((item) => item.id === poll.id);

            return exists ? current.map((item) => (item.id === poll.id ? poll : item)) : [poll, ...current];
        });
    }, []);

    const refresh = useCallback(async (): Promise<void> => {
        if (!active) {
            setPolls([]);

            return;
        }

        try {
            const data = await requestData<{ polls: PollView[] }>(routes.callPolls(classroomId));
            setPolls(data.polls);
        } catch {
            /* Keep the current polls. The next refresh tries again. */
        }
    }, [active, classroomId]);

    useEffect(() => {
        if (!active) {
            setPolls([]);

            return;
        }

        let cancelled = false;

        const load = async (): Promise<void> => {
            // Do not load polls while the tab is hidden. Loading resumes
            // when the tab becomes visible again.
            if (document.hidden) {
                return;
            }

            try {
                const data = await requestData<{ polls: PollView[] }>(routes.callPolls(classroomId));

                if (!cancelled) {
                    setPolls(data.polls);
                }
            } catch {
                /* Keep the last loaded poll list. */
            }
        };

        void load();
        const timer = window.setInterval(() => void load(), REFRESH_MS);
        const wake = (): void => {
            if (!document.hidden) {
                void load();
            }
        };

        document.addEventListener('visibilitychange', wake);

        return () => {
            cancelled = true;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', wake);
        };
    }, [active, classroomId]);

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
