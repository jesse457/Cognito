import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Fire,
    TrendUp,
} from '@phosphor-icons/react';
import EmptyState from '@/components/ui/EmptyState';
import FilterBar from '@/components/ui/FilterBar';
import FilterIndicators from '@/components/ui/FilterIndicators';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import Select from '@/components/ui/Select';
import LiveChip from '@/components/ui/LiveChip';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { Paginated } from '@/types';

/**
 * One call the student joined.
 *
 * @property id - The session ID.
 * @property classroom - The class name.
 * @property classroom_id - The class ID.
 * @property when - The session date and time, formatted for display.
 * @property duration - Time spent in the call, formatted for display.
 * @property live - Whether the call is still open.
 */
interface AttendanceSession {
    id: number;
    classroom: string;
    classroom_id: number;
    when: string;
    duration: string;
    live: boolean;
}

/**
 * Attendance totals for one class.
 *
 * @property id - The class ID.
 * @property name - The class name.
 * @property join_code - The class key.
 * @property course - The course name, or null if the class has no course.
 * @property sessions - The number of calls joined.
 * @property days - The number of days attended.
 * @property time_in_class - Total time in class, formatted for display.
 * @property last_attended - The date the student last attended, formatted for display.
 * @property last_on - The last attendance date, or null.
 */
interface ClassSummary {
    id: number;
    name: string;
    join_code: string;
    course: string | null;
    sessions: number;
    days: number;
    time_in_class: string;
    last_attended: string;
    last_on: string | null;
}

/**
 * Props for the student attendance page.
 *
 * @property filters - The selected class filter and number of days kept.
 * @property summary - Attendance totals for the selected period.
 * @property classrooms - Per-class attendance summaries.
 * @property sessions - Calls the student joined, newest first.
 */
interface AttendancePageProps {
    filters: { classroom: number | null; days: number };
    summary: {
        sessions: number;
        days: number;
        seconds: number;
        last_on: string | null;
        time_in_class: string;
        streak: number;
    };
    classrooms: ClassSummary[];
    sessions: Paginated<AttendanceSession>;
}

/**
 * The student attendance page.
 *
 * This page lists calls the student joined, with duration and status.
 * Attendance is recorded automatically and uses the same register as the
 * instructor view.
 *
 * @param props.filters - The selected class filter and number of days kept.
 * @param props.summary - Attendance totals for the selected period.
 * @param props.classrooms - Per-class attendance summaries.
 * @param props.sessions - Calls the student joined, newest first.
 * @returns The attendance page.
 */
export default function StudentAttendance({ filters, summary, classrooms, sessions }: AttendancePageProps) {
    const selected = classrooms.find((classroom) => classroom.id === filters.classroom) ?? null;

    function showClass(value: string): void {
        router.get(
            routes.student.attendance,
            value === '' ? {} : { classroom: value },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const activeCount = filters.classroom === null ? 0 : 1;
    const activeIndicators =
        selected === null
            ? []
            : [
                  {
                      id: 'classroom',
                      label: 'Class',
                      value: selected.name,
                      onRemove: () => showClass(''),
                  },
              ];

    return (
        <>
            <Head title="Attendance" />

            <PageHeader
                eyebrow="My classroom"
                title="Attendance"
                description="This list shows every call you joined. It is recorded automatically and uses the same register as your instructor sees."
                actions={
                    <FilterBar activeCount={activeCount} onReset={() => showClass('')} align="end">
                        <label className="block">
                            <span className="label">Class</span>
                            <Select
                                value={filters.classroom === null ? '' : String(filters.classroom)}
                                onChange={showClass}
                                options={[
                                    { value: '', label: 'All classes' },
                                    ...classrooms.map((classroom) => ({ value: String(classroom.id), label: classroom.name })),
                                ]}
                            />
                        </label>
                    </FilterBar>
                }
            />

            <FilterIndicators indicators={activeIndicators} onClearAll={() => showClass('')} />

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                <section className="card" aria-labelledby="history-heading">
                    <div className="card-head">
                        <div>
                            <h2 id="history-heading" className="section-title">
                                {selected === null ? 'All sessions' : selected.name}
                            </h2>
                            <p className="meta mt-0.5">Newest first. The last {filters.days} days are kept here.</p>
                        </div>
                        <span className="chip chip-neutral" role="status" aria-live="polite">
                            {pluralize(sessions.total, 'row')}
                        </span>
                    </div>

                    {sessions.total === 0 ? (
                        <EmptyState
                            title="No sessions yet"
                            body={
                                selected === null
                                    ? 'Join a call in any of your classes and it appears here with its duration.'
                                    : 'You have not joined a call in this class in the current window.'
                            }
                            action={
                                <Link href={routes.student.classrooms} className="btn btn-outline">
                                    Open my classes
                                </Link>
                            }
                        />
                    ) : (
                        <>
                        <div className="table-wrap hidden sm:block">
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th className="th">When</th>
                                        <th className="th">Class</th>
                                        <th className="th">In class</th>
                                        <th className="th">Status</th>
                                        <th className="th">
                                            <span className="sr-only">Open</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {sessions.data.map((session) => (
                                        <tr key={session.id} className="row-hover">
                                            <td className="td whitespace-nowrap text-ink tabular">{session.when}</td>
                                            <td className="td">
                                                <Link href={routes.student.classroom(session.classroom_id)} className="font-medium text-ink hover:text-brand">
                                                    {session.classroom}
                                                </Link>
                                            </td>
                                            <td className="td tabular">{session.duration}</td>
                                            <td className="td">
                                                {session.live ? (
                                                    <LiveChip label="In the call" />
                                                ) : (
                                                    <span className="chip chip-neutral">Completed</span>
                                                )}
                                            </td>
                                            <td className="td text-right">
                                                <Link
                                                    href={routes.call(session.classroom_id)}
                                                    className="btn btn-quiet btn-sm"
                                                    aria-label={`Rejoin live class for ${session.classroom}`}
                                                >
                                                    Rejoin
                                                    <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="divide-y divide-line sm:hidden">
                            {sessions.data.map((session) => (
                                <li key={session.id} className="px-4 py-3.5">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <Link
                                                href={routes.student.classroom(session.classroom_id)}
                                                className="block truncate text-[13.5px] font-medium text-ink hover:text-brand"
                                            >
                                                {session.classroom}
                                            </Link>
                                            <p className="meta mt-0.5">{session.when}</p>
                                        </div>
                                        {session.live ? (
                                            <LiveChip label="In the call" />
                                        ) : (
                                            <span className="chip chip-neutral">Completed</span>
                                        )}
                                    </div>
                                    <div className="mt-3 flex items-center justify-between gap-3 border-t border-line/70 pt-3">
                                        <span className="text-[12px] text-ink-muted">
                                            In class <span className="font-medium text-ink tabular">{session.duration}</span>
                                        </span>
                                        <Link
                                            href={routes.call(session.classroom_id)}
                                            className="btn btn-quiet btn-sm min-h-9"
                                            aria-label={`Rejoin live class for ${session.classroom}`}
                                        >
                                            Rejoin
                                            <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                        </Link>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        <Pagination paginator={sessions} />
                        </>
                    )}
                </section>

                <aside className="flex flex-col gap-4 lg:sticky lg:top-24" aria-label="Per-class attendance">
                    <section className="card">
                        <div className="card-head">
                            <div>
                                <h2 className="section-title">By class</h2>
                                <p className="meta mt-0.5">This shows calls and time in class for the same period.</p>
                            </div>
                            <TrendUp size={18} className="text-ink-soft" aria-hidden="true" />
                        </div>

                        {classrooms.length === 0 ? (
                            <EmptyState
                                title="No classes yet"
                                body="Join a class with its key and your attendance starts here."
                            />
                        ) : (
                            <ul className="divide-y divide-line">
                                {classrooms.map((classroom) => (
                                    <li key={classroom.id} className="px-4 py-2.5">
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <Link
                                                    href={routes.student.classroom(classroom.id)}
                                                    className="block truncate text-sm font-medium text-ink hover:text-brand"
                                                >
                                                    {classroom.name}
                                                </Link>
                                                <p className="mt-0.5 truncate text-xs text-ink-muted">
                                                    {classroom.course ?? 'Class'} · {classroom.last_attended}
                                                </p>
                                            </div>
                                            <span
                                                className={cn(
                                                    'chip shrink-0',
                                                    classroom.id === filters.classroom ? 'chip-brand' : 'chip-neutral',
                                                )}
                                            >
                                                {pluralize(classroom.sessions, 'call')}
                                            </span>
                                        </div>

                                        <div className="mt-2 flex items-center gap-3 text-[11px] text-ink-muted tabular">
                                            <span>{classroom.time_in_class}</span>
                                            <span aria-hidden="true">·</span>
                                            <span>{pluralize(classroom.days, 'day')}</span>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <div className="rounded-2xl border border-line bg-surface-sunken/60 p-4">
                        <p className="flex items-center gap-2 text-sm font-medium text-ink">
                            <Fire size={16} weight="duotone" className="text-brand" aria-hidden="true" />
                            How the streak works
                        </p>
                        <p className="mt-1.5 text-xs leading-relaxed text-ink-muted">
                            Every day you are in at least one class call counts. Missing a day resets the streak.
                            Yesterday still counts while today is open, so an evening class can keep the streak going.
                        </p>
                    </div>
                </aside>
            </div>
        </>
    );
}
