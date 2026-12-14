import { Head, router } from '@inertiajs/react';
import { Bell, Checks } from '@phosphor-icons/react';
import { useEffect } from 'react';
import EmptyState from '@/components/ui/EmptyState';
import Pagination from '@/components/ui/Pagination';
import { routes } from '@/lib/routes';
import type { Paginated } from '@/types';

/**
 * One notification on the notifications page.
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
 * Props for the notifications page.
 *
 * @property notifications - The paginated list of notifications, newest first.
 * @property unread - How many notifications are unread.
 */
interface NotificationsPageProps {
    notifications: Paginated<NotificationItem>;
    unread: number;
}

/**
 * The full notifications page.
 *
 * Every stored alert is listed newest first. Opening an alert marks it read
 * and follows its link when it has one. New alerts arriving over Reverb
 * refresh the list live.
 *
 * @param props.notifications - The paginated list of notifications.
 * @param props.unread - How many notifications are unread.
 * @returns The notifications page.
 */
export default function NotificationsIndex({ notifications, unread }: NotificationsPageProps) {
    useEffect(() => {
        function onLive(): void {
            router.reload({ only: ['notifications', 'unread'] });
        }

        window.addEventListener('cognita:notification', onLive);

        return () => window.removeEventListener('cognita:notification', onLive);
    }, []);

    function openItem(item: NotificationItem): void {
        const visit = (): void => {
            if (item.url !== null) {
                router.visit(item.url);
            }
        };

        if (item.read) {
            visit();
            return;
        }

        router.post(routes.notificationsRead(item.id), {}, { preserveScroll: true, onFinish: visit });
    }

    function markAllRead(): void {
        router.post(routes.notificationsReadAll, {}, { preserveScroll: true });
    }

    return (
        <>
            <Head title="Notifications" />

            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="page-title">Notifications</h1>
                    <p className="page-sub">
                        {unread > 0
                            ? `You have ${unread} unread ${unread === 1 ? 'notification' : 'notifications'}.`
                            : 'New assignments and scheduled classes appear here as soon as they happen.'}
                    </p>
                </div>

                {unread > 0 ? (
                    <button type="button" onClick={markAllRead} className="btn btn-outline">
                        <Checks size={15} aria-hidden="true" />
                        Mark all read
                    </button>
                ) : null}
            </header>

            <div className="card overflow-hidden">
                {notifications.data.length === 0 ? (
                    <EmptyState
                        title="No notifications yet"
                        body="When an instructor posts an assignment or schedules a class, it will show up here instantly."
                    />
                ) : (
                    <ul className="divide-y divide-line">
                        {notifications.data.map((item) => (
                            <li key={item.id}>
                                <button
                                    type="button"
                                    onClick={() => openItem(item)}
                                    className="flex w-full items-start gap-3 px-5 py-4 text-left transition hover:bg-surface-sunken"
                                >
                                    <span
                                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand-strong"
                                        aria-hidden="true"
                                    >
                                        <Bell size={16} weight="fill" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <span className="text-[13.5px] font-medium text-ink">{item.title}</span>
                                            {!item.read ? (
                                                <span className="chip chip-brand">New</span>
                                            ) : null}
                                        </span>
                                        <span className="mt-0.5 block text-[13px] leading-relaxed text-ink-muted">
                                            {item.body}
                                        </span>
                                        {item.created_at !== null ? (
                                            <span className="mt-1 block text-[11.5px] text-ink-soft">
                                                {item.created_at}
                                            </span>
                                        ) : null}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination paginator={notifications} />
            </div>
        </>
    );
}
