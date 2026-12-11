let current: string | null = null;

/**
 * Returns a stable identifier for this browser tab.
 *
 * The identifier is appended to the participant identity so that two tabs
 * signed in to the same account join as separate participants. It is kept in
 * memory and not stored in sessionStorage because browsers copy session
 * storage when a tab is duplicated. Two tabs with the same identifier would
 * be treated as one participant and the later connection would disconnect
 * the earlier one.
 *
 * @returns The tab identifier. The same value is returned on every call in this tab.
 */
export function tabSession(): string {
    current ??= create();

    return current;
}

function create(): string {
    const random = Math.random().toString(36).slice(2, 11).padEnd(6, '0');

    return random.slice(0, 12);
}
