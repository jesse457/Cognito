import { router } from '@inertiajs/react';
import Swal from 'sweetalert2';
import { ApiError, errorCodeSuffix } from '@/lib/http';
import { routes } from '@/lib/routes';

/** The kind of alert to show. Maps to a SweetAlert2 icon. */
export type AlertTone = 'success' | 'error' | 'warning' | 'info';

/**
 * Input for a notification alert.
 *
 * @property title - Short headline shown in bold.
 * @property text - Optional sentence under the headline explaining what happened.
 * @property tone - Alert kind. Defaults to "info".
 * @property duration - Milliseconds before the alert closes itself. 0 keeps it open until dismissed. Defaults to 5000.
 * @property action - Optional button rendered inside the alert.
 */
export interface NotifyInput {
    title: string;
    text?: string;
    tone?: AlertTone;
    duration?: number;
    action?: { label: string; onClick: () => void };
}

/**
 * Input for a confirmation dialog.
 *
 * @property title - Question shown as the headline.
 * @property text - Optional explanation of what confirming will do.
 * @property confirmLabel - Label for the confirm button. Defaults to "Yes".
 * @property cancelLabel - Label for the cancel button. Defaults to "Cancel".
 * @property danger - When true, the confirm button is styled as destructive and starts focused on Cancel.
 */
export interface ConfirmInput {
    title: string;
    text?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    danger?: boolean;
}

/** Generic message shown when a server or system error has no safe detail to share. */
export const GENERIC_ERROR_MESSAGE =
    'Something went wrong on our side. Please try again in a moment. If the problem keeps happening, contact support.';

/** How long an identical alert is suppressed after it was shown, in milliseconds. */
const DUPLICATE_WINDOW_MS = 2_500;

/** Last shown time per alert text, used to suppress duplicates during busy moments in a call. */
const lastShown = new Map<string, number>();

/**
 * Returns the theme colours for the current light or dark mode.
 *
 * @returns Object with background, text and icon colours for SweetAlert2.
 */
function alertTheme(): { background: string; color: string; backdrop: string; iconColor: string } {
    const dark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');

    return {
        background: dark ? '#101820' : '#ffffff',
        color: dark ? '#edf2f6' : '#1d2939',
        backdrop: dark ? 'rgba(4, 8, 12, 0.72)' : 'rgba(29, 41, 57, 0.38)',
        iconColor: dark ? '#34d399' : '#00b87c',
    };
}

/**
 * Escapes text so it can be placed safely inside alert HTML.
 *
 * @param value - Raw text.
 * @returns Text with HTML characters replaced by entities.
 */
function escapeHtml(value: string): string {
    return value
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
}

/**
 * Shows a notification alert using SweetAlert2.
 *
 * Repeated identical alerts within a few seconds are shown only once, so a
 * busy live call (for example several join and leave events) does not stack
 * up dialogs.
 *
 * @param input - Title, optional text, tone, auto-close duration and optional action button.
 * @returns Promise that resolves when the alert closes.
 */
export async function notify(input: NotifyInput): Promise<void> {
    const key = `${input.tone ?? 'info'}:${input.title}:${input.text ?? ''}`;
    const now = Date.now();
    const previous = lastShown.get(key);

    if (previous !== undefined && now - previous < DUPLICATE_WINDOW_MS) {
        return;
    }

    lastShown.set(key, now);

    const theme = alertTheme();
    const duration = input.duration ?? 5_000;

    await Swal.fire({
        toast: true,
        position: 'top',
        icon: input.tone ?? 'info',
        iconColor: input.tone === 'error' ? '#e5484d' : input.tone === 'warning' ? '#f5a524' : theme.iconColor,
        title: input.title,
        text: input.text,
        html:
            input.action === undefined
                ? undefined
                : `<button type="button" id="cognita-alert-action" class="btn btn-sm btn-primary">${escapeHtml(input.action.label)}</button>`,
        timer: duration > 0 ? duration : undefined,
        timerProgressBar: duration > 0,
        showConfirmButton: duration === 0,
        confirmButtonText: 'OK',
        showCloseButton: true,
        buttonsStyling: false,
        background: theme.background,
        color: theme.color,
        backdrop: false,
        width: 480,
        customClass: {
            popup: 'cognita-swal',
            title: 'cognita-swal-title',
            htmlContainer: 'cognita-swal-text',
            actions: 'cognita-swal-actions',
            confirmButton:
                'btn btn-primary !h-9 !rounded-lg !border !border-brand/25 !bg-brand !px-3.5 !text-[13px] !font-medium !text-white !shadow-none',
        },
        didOpen: () => {
            const button = document.getElementById('cognita-alert-action');

            button?.addEventListener('click', () => {
                input.action?.onClick();
                void Swal.close();
            });
        },
    });
}

/**
 * Converts an unknown thrown value into a message that is safe to show.
 *
 * Server errors (5xx) and unexpected client errors return a generic
 * sentence with no system details. Client errors (validation, permission,
 * conflicts) keep the short message sent by the server, because those
 * messages are written for users. The HTTP status is appended as an error
 * code so a user can report it when the problem keeps happening.
 *
 * @param error - The caught error, usually an ApiError from the http helper.
 * @returns A plain-language message describing the type of problem.
 */
export function friendlyErrorMessage(error: unknown): string {
    if (error instanceof ApiError) {
        const suffix = errorCodeSuffix(error.status);

        if (error.status >= 500) {
            return GENERIC_ERROR_MESSAGE + suffix;
        }

        if (error.status === 429) {
            return `You are doing that too quickly. Wait a moment and try again.${suffix}`;
        }

        if (error.status === 401) {
            return `Your session has ended. Sign in again to continue.${suffix}`;
        }

        if (error.status === 404) {
            return `We could not find what you were looking for. It may have been moved or deleted.${suffix}`;
        }

        return error.message.trim() !== '' ? error.message : GENERIC_ERROR_MESSAGE + suffix;
    }

    return GENERIC_ERROR_MESSAGE;
}

/**
 * Shows an error alert for a caught failure.
 *
 * @param error - The caught error.
 * @param title - Headline for the alert. Defaults to "That did not work".
 * @returns Promise that resolves when the alert closes.
 */
export async function notifyError(error: unknown, title = 'That did not work'): Promise<void> {
    await notify({
        title,
        text: friendlyErrorMessage(error),
        tone: 'error',
        duration: 7_000,
    });
}

/**
 * Asks the user to confirm an action with a SweetAlert2 dialog.
 *
 * @param input - Question, optional explanation and button labels.
 * @returns Promise resolving to true when the user confirms.
 */
export async function confirmAction(input: ConfirmInput): Promise<boolean> {
    const theme = alertTheme();

    const result = await Swal.fire({
        title: input.title,
        text: input.text,
        icon: input.danger === true ? 'warning' : 'question',
        iconColor: input.danger === true ? '#e5484d' : theme.iconColor,
        showCancelButton: true,
        confirmButtonText: input.confirmLabel ?? 'Yes',
        cancelButtonText: input.cancelLabel ?? 'Cancel',
        reverseButtons: true,
        focusCancel: input.danger === true,
        buttonsStyling: false,
        background: theme.background,
        color: theme.color,
        backdrop: theme.backdrop,
        customClass: {
            popup: 'cognita-swal',
            title: 'cognita-swal-title',
            htmlContainer: 'cognita-swal-text',
            actions: 'cognita-swal-actions',
            confirmButton:
                input.danger === true
                    ? 'btn btn-danger !h-9 !rounded-lg !border !border-danger/25 !bg-surface !px-3.5 !text-[13px] !font-medium !text-danger !shadow-none'
                    : 'btn btn-primary !h-9 !rounded-lg !border !border-brand/25 !bg-brand !px-3.5 !text-[13px] !font-medium !text-white !shadow-none',
            cancelButton:
                'btn btn-outline !h-9 !rounded-lg !border !border-line-strong !bg-surface !px-3.5 !text-[13px] !font-medium !text-ink !shadow-none',
        },
        showClass: { popup: 'cognita-swal-show' },
        hideClass: { popup: 'cognita-swal-hide' },
    });

    return result.isConfirmed;
}

/**
 * Warns a participant who presses the browser back button during a live call.
 *
 * @returns Promise resolving to true when the user chooses to leave the call.
 */
export async function warnBeforeLeavingCall(): Promise<boolean> {
    return confirmAction({
        title: 'Leave the live class?',
        text: 'You are still in the call. If you go back now, you will leave the lesson. You can rejoin with the same link when you are ready.',
        confirmLabel: 'Leave class',
        cancelLabel: 'Stay in class',
        danger: true,
    });
}

/**
 * Shows the sign-out confirmation dialog.
 *
 * @returns Promise resolving to true when the user confirms signing out.
 */
export async function confirmSignOut(): Promise<boolean> {
    return confirmAction({
        title: 'Sign out?',
        text: 'You will need to sign in again to get back to your classes.',
        confirmLabel: 'Sign out',
        cancelLabel: 'Stay signed in',
        danger: true,
    });
}

/**
 * Asks for confirmation and signs the user out when confirmed.
 *
 * @returns Promise that resolves when the dialog closes or the sign-out visit starts.
 */
export async function signOut(): Promise<void> {
    if (await confirmSignOut()) {
        router.post(routes.logout);
    }
}
