import { useCallback, useEffect, useState } from 'react';
import type { RefObject } from 'react';

/**
 * Fullscreen state for one element.
 *
 * @property active - Whether the element is shown fullscreen, either with
 *   the native Fullscreen API or with the CSS fallback.
 * @property native - Whether the browser supports element fullscreen.
 * @property toggle - Enters or exits fullscreen.
 * @property exit - Exits fullscreen.
 */
export interface FullscreenApi {
    active: boolean;
    native: boolean;
    toggle: () => void;
    exit: () => void;
}

/**
 * Controls fullscreen display for one element.
 *
 * Uses the native Fullscreen API when available. When it is unavailable, or
 * when the browser rejects a fullscreen request, uses a fixed CSS overlay
 * instead. Callers use the same active state for both methods.
 *
 * @param target - A ref to the element to show fullscreen.
 * @returns The fullscreen state and controls for the element.
 */
export function useFullscreen(target: RefObject<HTMLElement | null>): FullscreenApi {
    const [nativeActive, setNativeActive] = useState(false);
    const [fallback, setFallback] = useState(false);

    const native = typeof document !== 'undefined' && document.fullscreenEnabled === true;

    useEffect(() => {
        function onFullscreenChange(): void {
            setNativeActive(document.fullscreenElement !== null);
        }

        document.addEventListener('fullscreenchange', onFullscreenChange);

        return () => document.removeEventListener('fullscreenchange', onFullscreenChange);
    }, []);

    // Close the CSS fallback when Escape is pressed. The browser handles
    // Escape for native fullscreen.
    useEffect(() => {
        if (!fallback) {
            return;
        }

        function onKey(event: KeyboardEvent): void {
            if (event.key === 'Escape') {
                setFallback(false);
            }
        }

        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [fallback]);

    const exit = useCallback(() => {
        setFallback(false);

        if (document.fullscreenElement !== null) {
            void document.exitFullscreen().catch(() => undefined);
        }
    }, []);

    const toggle = useCallback(() => {
        const element = target.current;

        if (native && element !== null) {
            if (document.fullscreenElement !== null) {
                exit();

                return;
            }

            void element.requestFullscreen().catch(() => setFallback((current) => !current));

            return;
        }

        setFallback((current) => !current);
    }, [exit, native, target]);

    return { active: nativeActive || fallback, native, toggle, exit };
}
