import { router } from '@inertiajs/react';

/**
 * Navigates back to the previous page in the browser history, or to a fallback
 * route when there is no previous page to return to.
 *
 * @param fallback - The route to visit when browser history is empty.
 */
export function goBack(fallback: string): void {
    if (typeof window !== 'undefined' && window.history.length > 1) {
        window.history.back();
        return;
    }

    router.visit(fallback);
}
