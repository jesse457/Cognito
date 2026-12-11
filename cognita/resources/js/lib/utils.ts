import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/**
 * Combines class values and resolves conflicting Tailwind classes.
 *
 * @param inputs - Class values to combine.
 * @returns The combined class name.
 */
export function cn(...inputs: ClassValue[]): string {
    return twMerge(clsx(inputs));
}

/**
 * Returns the keyboard-focusable elements inside a container.
 *
 * @param container - The container element, or null.
 * @returns The focusable elements in tab order. Returns an empty array when
 *   container is null.
 */
export function focusableWithin(container: HTMLElement | null): HTMLElement[] {
    if (container === null) {
        return [];
    }

    return Array.from(
        container.querySelectorAll<HTMLElement>(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
    ).filter((node) => node.getClientRects().length > 0);
}

/**
 * Copies text to the clipboard.
 *
 * Falls back to selecting a hidden textarea and running the copy command
 * when the clipboard API fails.
 *
 * @param value - The text to copy.
 * @returns True when the text was copied. False when both methods fail.
 */
export async function copyText(value: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(value);

        return true;
    } catch {
        try {
            const area = document.createElement('textarea');
            area.value = value;
            area.setAttribute('readonly', '');
            area.style.position = 'absolute';
            area.style.left = '-9999px';
            document.body.appendChild(area);
            area.select();
            const ok = document.execCommand('copy');
            document.body.removeChild(area);

            return ok;
        } catch {
            return false;
        }
    }
}

/**
 * Formats a count with a singular or plural noun.
 *
 * @param count - The count to display.
 * @param singular - The noun form used when count is 1.
 * @param plural - The noun form to use for other counts. When omitted, the
 *   plural is derived from singular.
 * @returns The count and noun, such as "1 member" or "3 members".
 */
export function pluralize(count: number, singular: string, plural?: string): string {
    return `${count} ${count === 1 ? singular : (plural ?? pluralOf(singular))}`;
}

/**
 * Returns the English plural of a noun.
 *
 * @param singular - The singular noun.
 * @returns The plural noun.
 */
function pluralOf(singular: string): string {
    if (/(s|x|z|ch|sh)$/.test(singular)) {
        return `${singular}es`;
    }

    if (/[^aeiou]y$/.test(singular)) {
        return `${singular.slice(0, -1)}ies`;
    }

    return `${singular}s`;
}

/**
 * Formats a byte count with a binary unit.
 *
 * @param bytes - The byte count to format.
 * @returns The formatted size, such as "0 B" or "1.5 MB".
 */
export function formatBytes(bytes: number): string {
    if (!Number.isFinite(bytes) || bytes <= 0) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    const exponent = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
    const value = bytes / 1024 ** exponent;

    return `${value >= 10 || exponent === 0 ? Math.round(value) : value.toFixed(1)} ${units[exponent]}`;
}

/**
 * Parses an ISO date string.
 *
 * @param iso - The date string, or null.
 * @returns The parsed Date, or null when iso is null or invalid.
 */
function parseInstant(iso: string | null): Date | null {
    if (iso === null) {
        return null;
    }

    const at = new Date(iso);

    return Number.isNaN(at.getTime()) ? null : at;
}

/**
 * Formats a date and time for display.
 *
 * @param iso - The ISO date string to format, or null.
 * @returns A label such as "Today · 15:00" or "Tomorrow · 09:00", using the
 *   locale date and time format of the browser. Returns null when iso is
 *   null or invalid.
 */
export function formatMoment(iso: string | null): string | null {
    const at = parseInstant(iso);

    if (at === null) {
        return null;
    }

    const today = new Date();
    const tomorrow = new Date(today.getTime() + 86_400_000);
    const time = at.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    const sameDay = (left: Date, right: Date): boolean =>
        left.getFullYear() === right.getFullYear() &&
        left.getMonth() === right.getMonth() &&
        left.getDate() === right.getDate();

    if (sameDay(at, today)) {
        return `Today · ${time}`;
    }

    if (sameDay(at, tomorrow)) {
        return `Tomorrow · ${time}`;
    }

    return `${at.toLocaleDateString([], { weekday: 'short', day: 'numeric', month: 'short' })} · ${time}`;
}

/**
 * Formats the time until a future date.
 *
 * @param iso - The ISO date string to format, or null.
 * @returns A label such as "in 25 min", or null when iso is null, invalid,
 *   or not in the future.
 */
export function formatUntil(iso: string | null): string | null {
    const at = parseInstant(iso);

    if (at === null) {
        return null;
    }

    const minutes = Math.round((at.getTime() - Date.now()) / 60000);

    if (minutes <= 0) {
        return null;
    }

    if (minutes < 60) {
        return `in ${minutes} min`;
    }

    const hours = Math.round(minutes / 60);

    if (hours < 24) {
        return `in ${hours} h`;
    }

    const days = Math.round(hours / 24);

    return days === 1 ? 'tomorrow' : `in ${days} days`;
}

/**
 * Returns the initials of a name.
 *
 * @param name - The name to read.
 * @returns Up to two uppercase initials, or "?" when the name has no letters.
 */
export function initialsOf(name: string): string {
    return (
        name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('') || '?'
    );
}
