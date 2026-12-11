import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { notify } from '@/lib/alerts';
import type { SharedProps } from '@/types';

/**
 * Shows the server's one-shot flash messages as SweetAlert2 alerts.
 *
 * The flash values come from shared Inertia props (`success` or `error`).
 * Each message is shown once per page visit. This component renders nothing.
 *
 * @returns Nothing. It only triggers alerts.
 */
export default function Flash() {
    const { flash } = usePage<SharedProps>().props;
    const shown = useRef<string | null>(null);

    const message = flash?.success ?? flash?.error ?? null;
    const tone = flash?.success ? 'success' : 'error';

    useEffect(() => {
        if (message === null || shown.current === message) {
            return;
        }

        shown.current = message;
        void notify({ title: message, tone, duration: 6_000 });
    }, [message, tone]);

    return null;
}
