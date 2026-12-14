import { Link, router, usePage } from '@inertiajs/react';
import { Bell, Checks } from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { csrfToken } from '@/lib/http';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * One notification shown in the bell panel.
 *
 * @property id - The notification ID.
 * @property title - The alert title.
 * @property body - The alert body text.
 * @property kind - The alert kind, such as assignment or session.
 * @property url - The page the alert links to, or null.
 * @property read - Whether the alert has been read.
 * @property created_at - A human relative time, such as "5 minutes ago".
 */
interface NotificationItem {
    id: string;
    title: string;
    body: string;
    kind: string;
    url: string | null;
    read: boolean;
    created_at: string | null;
}

/**
 * Sends a JSON request to a notification endpoint.
 *
 * @param url - The endpoint path.
 * @param init - Optional fetch options.
 * @returns The parsed JSON body.
 */
async function fetchJson(url: string, init: RequestInit = {}): Promise<{ data: NotificationItem[]; unread: number }> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(init.headers ?? {}) },
        ...init,
    });

    if (!response.ok) {
        throw new Error(`Request failed (${response.status}).`);
    }

    return (await response.json()) as { data: NotificationItem[]; unread: number };
}

/**
 * The dashboard notification bell and its panel.
 *
 * The badge shows the unread count shared by the server. Opening the panel
 * loads the latest stored alerts. Clicking an alert marks it read and opens
 * its page. Live alerts also arrive as toasts through Reverb, so the panel is
 * the durable copy.
 *
 * @returns The bell button and dropdown panel.
 */
export default function NotificationBell(): ReactNode {
    const page = usePage<SharedProps>();
    const sharedUnread = page.props.notifications?.unread ?? 0;

    const [open, setOpen] = useState(false);
    const [items, setItems] = useState<NotificationItem[]>([]);
    const [unread, setUnread] = useState(sharedUnread);
    const [loading, setLoading] = useState(false);
    const wrapper = useRef<HTMLDivElement>(null);

    useEffect(() => {
        setUnread(sharedUnread);
    }, [sharedUnread]);

    // Live badge: a Reverb notification bumps the count and joins the open
    // panel immediately, with no click or reload required.
    useEffect(() => {
        function onLive(event: Event): void {
            const payload = (event as CustomEvent<{ id?: string; data?: Partial<NotificationItem>; title?: string; body?: string; kind?: string; url?: string | null }>).detail;
            const data = payload.data ?? payload;

            const item: NotificationItem = {
                id: payload.id ?? `live-${Date.now()}`,
                title: data.title ?? 'Class update',
                body: data.body ?? '',
                kind: data.kind ?? 'notification',
                url: data.url ?? null,
                read: false,
                created_at: 'Just now',
            };

            setUnread((current) => current + 1);
            setItems((current) => [item, ...current.filter((entry) => entry.id !== item.id)].slice(0, 20));
        }

        window.addEventListener('cognita:notification', onLive);

        return () => window.removeEventListener('cognita:notification', onLive);
    }, []);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onPointerDown = (event: MouseEvent): void => {
            if (wrapper.current !== null && !wrapper.current.contains(event.target as Node)) {
                setOpen(false);
            }
        };

        const onKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('mousedown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    async function load(): Promise<void> {
        setLoading(true);

        try {
            const payload = await fetchJson(routes.notifications);
            setItems(payload.data);
            setUnread(payload.unread);
        } catch {
            setItems([]);
        } finally {
            setLoading(false);
        }
    }

    function toggle(): void {
        const next = !open;
        setOpen(next);

        if (next) {
            void load();
        }
    }

    async function openItem(item: NotificationItem): Promise<void> {
        setOpen(false);

        if (!item.read) {
            try {
                const payload = await fetchJson(routes.notificationsRead(item.id), {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken() },
                });
                setUnread(payload.unread);
            } catch {
                /* Navigation still happens below. */
            }
        }

        if (item.url !== null) {
            router.visit(item.url);
        }
    }

    async function markAllRead(): Promise<void> {
        try {
            await fetchJson(routes.notificationsReadAll, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken() },
            });
            setUnread(0);
            setItems((current) => current.map((item) => ({ ...item, read: true })));
        } catch {
            /* Keep the current state when the request fails. */
        }
    }

    return (
        <div className="relative" ref={wrapper}>
            <button
                type="button"
                onClick={toggle}
                aria-haspopup="menu"
                aria-expanded={open}
                aria-label={unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'}
                className={cn(
                    'btn btn-quiet btn-icon btn-sm relative',
                    open && 'bg-surface-sunken',
                )}
            >
                <Bell size={18} aria-hidden="true" />
                {unread > 0 ? (
                    <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[9px] leading-none font-bold text-white">
                        {unread > 99 ? '99+' : unread}
                    </span>
                ) : null}
            </button>

            {open ? (
                <div
                    role="menu"
                    aria-label="Notifications"
                    className="card absolute top-full right-0 z-50 mt-2 w-[340px] max-w-[90vw] overflow-hidden shadow-float"
                >
                    <div className="flex items-center justify-between border-b border-line px-4 py-3">
                        <p className="text-[13px] font-semibold text-ink">Notifications</p>
                        {unread > 0 ? (
                            <button
                                type="button"
                                onClick={() => void markAllRead()}
                                className="inline-flex items-center gap-1 text-[12px] font-medium text-brand transition-colors hover:text-brand-strong"
                            >
                                <Checks size={13} aria-hidden="true" />
                                Mark all read
                            </button>
                        ) : null}
                    </div>

                    {loading ? (
                        <p className="px-4 py-6 text-center text-[12.5px] text-ink-muted">Loading notifications…</p>
                    ) : items.length === 0 ? (
                        <p className="px-4 py-6 text-center text-[12.5px] leading-relaxed text-ink-muted">
                            No notifications yet. New assignments and scheduled classes will appear here.
                        </p>
                    ) : (
                        <ul className="max-h-80 divide-y divide-line overflow-y-auto">
                            {items.map((item) => (
                                <li key={item.id}>
                                    <button
                                        type="button"
                                        onClick={() => void openItem(item)}
                                        className="flex w-full items-start gap-2.5 px-4 py-3 text-left transition hover:bg-surface-sunken"
                                    >
                                        {!item.read ? (
                                            <span
                                                className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand"
                                                aria-label="Unread"
                                            />
                                        ) : (
                                            <span className="mt-1.5 h-2 w-2 shrink-0" aria-hidden="true" />
                                        )}
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-[13px] font-medium text-ink">
                                                {item.title}
                                            </span>
                                            <span className="block text-[12px] leading-relaxed text-ink-muted">
                                                {item.body}
                                            </span>
                                            {item.created_at !== null ? (
                                                <span className="mt-0.5 block text-[11px] text-ink-soft">
                                                    {item.created_at}
                                                </span>
                                            ) : null}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}

                    <div className="border-t border-line px-4 py-2.5 text-center">
                        <Link
                            href={routes.notifications}
                            onClick={() => setOpen(false)}
                            className="text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong hover:underline"
                        >
                            View all notifications
                        </Link>
                    </div>
                </div>
            ) : null}
        </div>
    );
}
