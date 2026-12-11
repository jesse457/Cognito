import { Link } from '@inertiajs/react';
import { ArrowRight, Key, Microphone } from '@phosphor-icons/react';
import { routes } from '@/lib/routes';
import type { ActivityEntry } from '@/types';

/**
 * A list of recent activity, newest first.
 *
 * Each item is an event recorded by the server, such as a call or a class
 * key action. Each item links to the page that shows the details for that
 * event.
 *
 * @param props - The activity items to show.
 * @param props.items - The activity entries, in the order they are shown.
 * @returns The activity list element.
 */
export default function ActivityFeed({ items }: { items: ActivityEntry[] }) {
    return (
        <ul className="divide-y divide-line">
            {items.map((item) => (
                <li key={item.id}>
                    <Link
                        href={
                            item.kind === 'call'
                                ? routes.instructor.classroomAttendance(item.classroom_id, item.date ?? undefined)
                                : routes.instructor.classroom(item.classroom_id)
                        }
                        className="group flex items-center gap-3 px-4 py-2.5 transition-colors hover:bg-surface-sunken/60"
                    >
                        <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted">
                            {item.kind === 'call' ? (
                                <Microphone size={15} weight="duotone" aria-hidden="true" />
                            ) : (
                                <Key size={15} weight="duotone" aria-hidden="true" />
                            )}
                        </span>

                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-[13px] font-medium text-ink">{item.title}</span>
                            <span className="block truncate text-[12px] text-ink-muted">{item.meta}</span>
                        </span>

                        <span className="shrink-0 text-right">
                            <span className="block text-[11px] whitespace-nowrap text-ink-soft tabular">{item.at}</span>
                        </span>

                        <ArrowRight
                            size={14}
                            weight="bold"
                            aria-hidden="true"
                            className="shrink-0 text-ink-soft opacity-0 transition-opacity group-hover:opacity-100"
                        />
                    </Link>
                </li>
            ))}
        </ul>
    );
}
