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

type PrefixedDocument = Document & {
    webkitFullscreenEnabled?: boolean;
    webkitFullscreenElement?: Element | null;
    webkitExitFullscreen?: () => Promise<void> | void;
};

type PrefixedElement = HTMLElement & {
    webkitRequestFullscreen?: () => Promise<void> | void;
};

/**
 * The element currently shown fullscreen, across vendor prefixes.
 *
 * @returns The fullscreen element, or null.
 */
function fullscreenElement(): Element | null {
    const doc = document as PrefixedDocument;

    return document.fullscreenElement ?? doc.webkitFullscreenElement ?? null;
}

/**
 * Whether the browser offers element fullscreen (not just video).
 *
 * iPhone Safari reports false here: it can fullscreen a `<video>` but no
 * other element, so callers fall back to the CSS overlay there.
 *
 * @returns Whether native element fullscreen is available.
 */
function nativeSupported(): boolean {
    const doc = document as PrefixedDocument;

    return document.fullscreenEnabled === true || doc.webkitFullscreenEnabled === true;
}

/**
 * Controls fullscreen display for one element.
 *
 * Uses the native Fullscreen API when available, including the webkit
 * prefixed variant older mobile browsers still ship. When native support
 * is missing, the request method is absent, or the browser rejects the
 * request (which phones in frames or picture-in-picture often do),
 * a fixed CSS overlay is used instead. Callers use the same active state
 * for both methods.
 *
 * @param target - A ref to the element to show fullscreen.
 * @returns The fullscreen state and controls for the element.
 */
export function useFullscreen(target: RefObject<HTMLElement | null>): FullscreenApi {
    const [nativeActive, setNativeActive] = useState(false);
    const [fallback, setFallback] = useState(false);

    const native = typeof document !== 'undefined' && nativeSupported();

    useEffect(() => {
        function onFullscreenChange(): void {
            setNativeActive(fullscreenElement() !== null);
        }

        document.addEventListener('fullscreenchange', onFullscreenChange);
        document.addEventListener('webkitfullscreenchange', onFullscreenChange);

        return () => {
            document.removeEventListener('fullscreenchange', onFullscreenChange);
            document.removeEventListener('webkitfullscreenchange', onFullscreenChange);
        };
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

        if (fullscreenElement() !== null) {
            const doc = document as PrefixedDocument;

            try {
                const result = document.exitFullscreen?.() ?? doc.webkitExitFullscreen?.();

                if (result instanceof Promise) {
                    void result.catch(() => undefined);
                }
            } catch {
                // Older mobile browsers throw instead of rejecting.
            }
        }
    }, []);

    const toggle = useCallback(() => {
        const element = target.current as PrefixedElement | null;

        if (nativeActive || fallback) {
            exit();

            return;
        }

        if (element === null || !nativeSupported()) {
            setFallback(true);

            return;
        }

        const request = element.requestFullscreen ?? element.webkitRequestFullscreen;

        if (request === undefined) {
            setFallback(true);

            return;
        }

        try {
            // Older engines return no promise; only promise implementations
            // can reject, and a rejection means "use the overlay".
            const result = request.call(element);

            if (result instanceof Promise) {
                void result.catch(() => setFallback(true));
            }
        } catch {
            setFallback(true);
        }
    }, [exit, fallback, nativeActive, target]);

    return { active: nativeActive || fallback, native, toggle, exit };
}
