import { Link } from '@inertiajs/react';
import { CaretRight, CheckCircle, Clock } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * One course row in the course table.
 *
 * @property id - Unique identifier for the course.
 * @property title - The course title shown in the first column.
 * @property subtitle - Optional text shown under the course title.
 * @property percent - The completion percentage for the course, from 0 to 100.
 * @property detail - The content shown in the detail column.
 * @property href - The URL that the course row links to.
 */
export interface CourseTableRow {
    id: number;
    title: string;
    subtitle?: string | null;
    percent: number;
    detail: ReactNode;
    href: string;
}

interface CourseTableProps {
    rows: CourseTableRow[];
    detailLabel?: string;
    empty?: ReactNode;
}

const AVATAR_TONES = [
    'bg-orange-50 text-orange-500 dark:bg-orange-500/10 dark:text-orange-400',
    'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400',
    'bg-brand-soft text-brand',
    'bg-violet-50 text-violet-500 dark:bg-violet-500/10 dark:text-violet-400',
] as const;

/** The round initial that starts each course row. */
function CourseAvatar({ title, index }: { title: string; index: number }) {
    return (
        <span
            className={cn(
                'flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[12px] font-semibold uppercase',
                AVATAR_TONES[index % AVATAR_TONES.length],
            )}
            aria-hidden="true"
        >
            {title.slice(0, 1)}
        </span>
    );
}

/** The completion badge shared by the table and the phone cards. */
function StatusChip({ completed }: { completed: boolean }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium whitespace-nowrap',
                completed
                    ? 'border-brand/30 bg-brand-soft/50 text-brand'
                    : 'border-line-strong text-ink-muted',
            )}
        >
            {completed ? (
                <CheckCircle size={12} weight="bold" aria-hidden="true" />
            ) : (
                <Clock size={12} aria-hidden="true" />
            )}
            {completed ? 'Completed' : 'In progress'}
        </span>
    );
}

/**
 * A table of courses with progress and status.
 *
 * Each row shows the course title, a progress bar with a percentage, a
 * detail value, and a status of Completed or In progress.
 *
 * @param props - Table rows and labels.
 * @param props.rows - The course rows to show.
 * @param props.detailLabel - The heading of the detail column. Defaults to "Lessons".
 * @param props.empty - The message shown when there are no rows. Defaults to a message that no courses exist yet.
 * @returns The course table, or the empty message when there are no rows.
 */
export default function CourseTable({ rows, detailLabel = 'Lessons', empty }: CourseTableProps) {
    if (rows.length === 0) {
        return (
            <p className="px-5 pb-5 text-[13px] leading-relaxed text-ink-muted">
                {empty ?? 'No courses yet.'}
            </p>
        );
    }

    return (
        <>
        <div className="hidden overflow-x-auto sm:block">
            <table className="w-full min-w-[560px] text-left text-[13px]">
                <thead>
                    <tr className="border-y border-line bg-surface-sunken/60 text-[11.5px] font-medium text-ink-soft">
                        <th scope="col" className="px-5 py-2.5 font-medium">Course name</th>
                        <th scope="col" className="px-3 py-2.5 font-medium">Progress</th>
                        <th scope="col" className="hidden px-3 py-2.5 font-medium sm:table-cell">{detailLabel}</th>
                        <th scope="col" className="px-3 py-2.5 font-medium">Status</th>
                        <th scope="col" className="w-10 px-3 py-2.5">
                            <span className="sr-only">Open</span>
                        </th>
                    </tr>
                </thead>

                <tbody className="divide-y divide-line">
                    {rows.map((row, index) => {
                        const percent = Math.min(100, Math.max(0, Math.round(row.percent)));
                        const completed = percent >= 100;

                        return (
                            <tr key={row.id} className="group transition-colors hover:bg-surface-sunken/40">
                                <td className="px-5 py-3">
                                    <Link href={row.href} className="flex items-center gap-3">
                                        <CourseAvatar title={row.title} index={index} />
                                        <span className="min-w-0">
                                            <span className="block max-w-[220px] truncate font-medium text-ink transition-colors group-hover:text-brand">
                                                {row.title}
                                            </span>
                                            {row.subtitle === undefined || row.subtitle === null ? null : (
                                                <span className="block max-w-[220px] truncate text-[11.5px] text-ink-soft">
                                                    {row.subtitle}
                                                </span>
                                            )}
                                        </span>
                                    </Link>
                                </td>

                                <td className="px-3 py-3">
                                    <div className="flex items-center gap-2.5">
                                        <div className="h-1.5 w-[110px] overflow-hidden rounded-full bg-surface-sunken">
                                            <div
                                                className={cn(
                                                    'h-full rounded-full',
                                                    completed ? 'bg-brand' : 'bg-orange-400',
                                                )}
                                                style={{ width: `${percent}%` }}
                                            />
                                        </div>
                                        <span className="w-8 text-[11.5px] text-ink-muted tabular">{percent}%</span>
                                    </div>
                                </td>

                                <td className="hidden px-3 py-3 text-[12.5px] text-ink-muted tabular sm:table-cell">
                                    {row.detail}
                                </td>

                                <td className="px-3 py-3">
                                    <StatusChip completed={completed} />
                                </td>

                                <td className="px-3 py-3 text-right">
                                    <Link
                                        href={row.href}
                                        className="inline-flex h-7 w-7 items-center justify-center rounded-md text-ink-soft transition-colors hover:bg-surface-sunken hover:text-ink"
                                        aria-label={`Open ${row.title}`}
                                    >
                                        <CaretRight size={14} weight="bold" aria-hidden="true" />
                                    </Link>
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>

        <ul className="divide-y divide-line border-t border-line sm:hidden">
            {rows.map((row, index) => {
                const percent = Math.min(100, Math.max(0, Math.round(row.percent)));
                const completed = percent >= 100;

                return (
                    <li key={row.id}>
                        <Link href={row.href} className="flex items-start gap-3 px-4 py-3.5">
                            <CourseAvatar title={row.title} index={index} />
                            <span className="min-w-0 flex-1">
                                <span className="flex items-start justify-between gap-2">
                                    <span className="min-w-0">
                                        <span className="block truncate text-[13.5px] font-medium text-ink">
                                            {row.title}
                                        </span>
                                        {row.subtitle === undefined || row.subtitle === null ? null : (
                                            <span className="mt-0.5 block truncate text-[11.5px] text-ink-soft">
                                                {row.subtitle}
                                            </span>
                                        )}
                                    </span>
                                    <StatusChip completed={completed} />
                                </span>

                                <span className="mt-2 flex items-center gap-2.5">
                                    <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-sunken">
                                        <span
                                            className={cn(
                                                'block h-full rounded-full',
                                                completed ? 'bg-brand' : 'bg-orange-400',
                                            )}
                                            style={{ width: `${percent}%` }}
                                        />
                                    </span>
                                    <span className="w-8 text-right text-[11.5px] text-ink-muted tabular">
                                        {percent}%
                                    </span>
                                </span>

                                <span className="mt-2 flex items-center justify-between gap-2 text-[12px] text-ink-muted">
                                    <span className="min-w-0 truncate">
                                        <span className="text-ink-soft">{detailLabel}: </span>
                                        {row.detail}
                                    </span>
                                    <CaretRight
                                        size={14}
                                        weight="bold"
                                        className="shrink-0 text-ink-soft"
                                        aria-hidden="true"
                                    />
                                </span>
                            </span>
                        </Link>
                    </li>
                );
            })}
        </ul>
        </>
    );
}
