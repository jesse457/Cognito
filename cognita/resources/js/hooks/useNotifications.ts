import { usePage } from '@inertiajs/react';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useEffect } from 'react';
import { notify } from '@/lib/alerts';
import type { SharedProps } from '@/types';

/** The payload Laravel sends for a broadcast notification. */
interface BroadcastNotification {
    id?: string;
    type?: string;
    kind?: string;
    title?: string;
    body?: string;
    url?: string | null;
    classroom_id?: number | null;
    data?: {
        kind?: string;
        title?: string;
        body?: string;
        url?: string | null;
        classroom_id?: number | null;
    };
}

/**
 * Subscribes the signed-in user to their private Reverb channel.
 *
 * Every student has a private channel named after their account. When an
 * instructor posts an assignment or schedules a session, the queued
 * notification is stored and broadcast to that channel, so a student inside
 * the live room sees a toast immediately. The connection is closed when the
 * page unmounts. The hook does nothing when broadcasting is not configured or
 * no user is signed in.
 */
export function useNotifications(): void {
    const { broadcasting, auth } = usePage<SharedProps>().props;
    const userId = auth.user?.id ?? null;

    useEffect(() => {
        if (!broadcasting.enabled || broadcasting.key === null || userId === null) {
            return;
        }

        // Echo expects Pusher on the global scope for the Reverb broadcaster.
        (window as unknown as { Pusher?: typeof Pusher }).Pusher = Pusher;

        const echo = new Echo({
            broadcaster: 'reverb',
            key: broadcasting.key,
            wsHost: broadcasting.host ?? window.location.hostname,
            wsPort: broadcasting.port,
            wssPort: broadcasting.port,
            forceTLS: broadcasting.scheme === 'https',
            enabledTransports: ['ws', 'wss'],
            disableStats: true,
        });

        const channel = echo.private(`App.Models.User.${userId}`);

        channel.notification((payload: BroadcastNotification) => {
            const data = payload.data ?? payload;
            const title = data.title ?? 'Class update';
            const body = data.body ?? '';

            void notify({
                title,
                text: body,
                tone: 'info',
                duration: 8_000,
            });

            // Let the dashboard bell update its unread badge (and any open
            // panel or notifications page) immediately, without a reload.
            if (typeof window !== 'undefined') {
                window.dispatchEvent(new CustomEvent('cognita:notification', { detail: payload }));
            }
        });

        return () => {
            echo.disconnect();
        };
    }, [broadcasting.enabled, broadcasting.key, broadcasting.host, broadcasting.port, broadcasting.scheme, userId]);
}
