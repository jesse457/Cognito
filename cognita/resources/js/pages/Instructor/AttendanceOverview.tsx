import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Microphone,
} from '@phosphor-icons/react';
import EmptyState from '@/components/ui/EmptyState';
import DateTimePicker from '@/components/ui/DateTimePicker';
import { Field, TextInput } from '@/components/ui/Field';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';

/**
 * Attendance totals for one class on the selected day.
 *
 * @property id - The class ID.
 * @property name - The class name.
 * @property course - The course name, or null if the class has no course.
 * @property members - The number of enrolled students.
 * @property present - The number of students present.
 * @property absent - The number of students absent.
 * @property rate - The attendance rate as a percentage, or null if there is no data.
 * @property live - Whether a call is currently open for the class.
 * @property date - The date these totals apply to.
 */
interface AttendanceRow {
    id: number;
    name: string;
    course: string | null;
    members: number;
    present: number;
    absent: number;
    rate: number | null;
    live: boolean;
    date: string;
}

/**
 * Attendance totals for one day in the seven-day trend.
 *
 * @property date - The date in YYYY-MM-DD format.
 * @property label - The short day label shown under the chart.
 * @property day - The day of the month shown under the chart.
 * @property present - The number of distinct students in a call that day.
 * @property total - The total number of enrolled students that day.
 * @property rate - The attendance rate as a percentage, or null if there is no data.
 */
interface TrendDay {
    date: string;
    label: string;
    day: string;
    present: number;
    total: number;
    rate: number | null;
}

/**
 * Props for the instructor attendance overview page.
 *
 * @property filters - The selected attendance date.
 * @property stats - Attendance totals across all classes for the selected day.
 * @property report - Per-class attendance rows and the seven-day trend.
 */
interface AttendanceOverviewProps {
    filters: { date: string };
    stats: { classes: number; students: number; present: number; absent: number; rate: number | null };
    report: {
        date: string;
        date_label: string;
        today: string;
        rows: AttendanceRow[];
        trend: TrendDay[];
    };
}

/**
 * Returns the chip class for an attendance rate.
 *
 * @param rate - The attendance rate as a percentage, or null if there is no data.
 * @returns The chip class name.
 */
function rateTone(rate: number | null): string {
    if (rate === null) return 'chip-neutral';
    if (rate >= 75) return 'chip-live';
    if (rate >= 40) return 'chip-warn';
    return 'chip-danger';
}

/**
 * The instructor attendance overview page.
 *
 * This page shows attendance totals across all classes for the selected
 * day, a seven-day trend, and per-class totals. The instructor can open
 * a class register from this page.
 *
 * @param props.filters - The selected attendance date.
 * @param props.stats - Attendance totals across all classes for the selected day.
 * @param props.report - Per-class attendance rows and the seven-day trend.
 * @returns The attendance overview page.
 */
export default function InstructorAttendanceOverview({ filters, stats, report }: AttendanceOverviewProps) {
    function showDate(date: string): void {
        if (date === '') {
            return;
        }

        router.get(
            routes.instructor.attendance,
            date === report.today ? {} : { date },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Attendance" />

            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="page-title">Attendance</h1>
                    <p className="page-sub">
                        This page shows attendance across all classes for {report.date_label.toLowerCase()}. Open a
                        class register to see names, first joined times, time in class, and downloads.
                    </p>
                </div>

                <div className="flex flex-wrap items-end gap-2">
                    <div className="w-[190px]">
                        <Field label="Day" htmlFor="attendance-overview-date">
                            {(id) => (
                                <DateTimePicker
                                    id={id}
                                    value={filters.date}
                                    onChange={(value) => showDate(value)}
                                    ariaLabel="Attendance day"
                                />
                            )}
                        </Field>
                    </div>
                    <Link
                        href={routes.instructor.attendance}
                        className={cn('btn btn-outline', filters.date === report.today && 'btn-tonal')}
                    >
                        Today
                    </Link>
                </div>
            </header>

            <section className="card p-4" aria-labelledby="trend-heading">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="trend-heading" className="section-title">
                            Seven-day trend
                        </h2>
                        <p className="meta mt-0.5">
                            This chart shows the number of distinct students in a call each day. It ends on{' '}
                            {report.date_label}.
                        </p>
                    </div>
                    <span className="chip chip-neutral">unique students</span>
                </div>

                <div className="mt-5 flex items-end gap-2 sm:gap-3">
                    {report.trend.map((day) => (
                        <div key={day.date} className="flex min-w-0 flex-1 flex-col items-center gap-2">
                            <span className="text-[11px] font-semibold text-ink tabular">{day.present}</span>
                            <div className="flex h-28 w-full items-end rounded-lg bg-surface-sunken/70 p-1">
                                <div
                                    className={cn(
                                        'w-full rounded-md transition-[height]',
                                        day.date === report.date ? 'bg-brand' : 'bg-brand/45',
                                    )}
                                    style={{ height: `${Math.max(day.present === 0 ? 2 : 6, day.rate ?? 0)}%` }}
                                    title={`${day.label} ${day.day}: ${pluralize(day.present, 'student')} (${day.rate ?? 0}%)`}
                                />
                            </div>
                            <div className="text-center">
                                <p className="text-[11px] font-medium text-ink">{day.label}</p>
                                <p className="text-[10px] text-ink-soft tabular">{day.day}</p>
                            </div>
                        </div>
                    ))}
                </div>
            </section>

            <section className="card" aria-labelledby="class-attendance-heading">
                <div className="card-head">
                    <div>
                        <h2 id="class-attendance-heading" className="section-title">
                            By class
                        </h2>
                        <p className="meta mt-0.5">
                            {stats.present} of {stats.students} present on {report.date_label}.
                        </p>
                    </div>
                    <span className={cn('chip', rateTone(stats.rate))}>
                        {stats.rate === null ? 'No data' : `${stats.rate}% attendance`}
                    </span>
                </div>

                {report.rows.length === 0 ? (
                    <EmptyState
                        title="No classes yet"
                        body="Create a class and share its key. Attendance records appear here after students join a call."
                        action={
                            <Link href={routes.instructor.classrooms} className="btn btn-outline">
                                Go to classes
                            </Link>
                        }
                    />
                ) : (
                    <div className="table-wrap">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th className="th">Class</th>
                                    <th className="th">Enrolled</th>
                                    <th className="th">Present</th>
                                    <th className="th">Absent</th>
                                    <th className="th">Rate</th>
                                    <th className="th">Status</th>
                                    <th className="th">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.rows.map((row) => (
                                    <tr key={row.id} className="row-hover">
                                        <td className="td">
                                            <Link href={routes.instructor.classroom(row.id)} className="font-medium text-ink hover:text-brand">
                                                {row.name}
                                            </Link>
                                            <span className="block text-xs text-ink-soft">
                                                {row.course ?? 'Unassigned course'}
                                            </span>
                                        </td>
                                        <td className="td tabular">{row.members}</td>
                                        <td className="td tabular text-ink">{row.present}</td>
                                        <td className="td tabular">{row.absent}</td>
                                        <td className="td">
                                            <div className="flex items-center gap-2">
                                                <div className="h-1.5 w-20 overflow-hidden rounded-full bg-surface-sunken">
                                                    <div
                                                        className={cn(
                                                            'h-full rounded-full',
                                                            (row.rate ?? 0) >= 75
                                                                ? 'bg-live'
                                                                : (row.rate ?? 0) >= 40
                                                                  ? 'bg-warn'
                                                                  : 'bg-danger',
                                                        )}
                                                        style={{ width: `${row.rate ?? 0}%` }}
                                                    />
                                                </div>
                                                <span className="text-xs tabular">
                                                    {row.rate === null ? '—' : `${row.rate}%`}
                                                </span>
                                            </div>
                                        </td>
                                        <td className="td">
                                            {row.live ? (
                                                <span className="chip chip-live">
                                                    <span className="live-dot" aria-hidden="true" />
                                                    Live
                                                </span>
                                            ) : (
                                                <span className="chip chip-neutral">Closed</span>
                                            )}
                                        </td>
                                        <td className="td text-right">
                                            <div className="flex justify-end gap-1.5">
                                                <Link href={routes.instructor.classroomAttendance(row.id, row.date)} className="btn btn-outline btn-sm">
                                                    Register
                                                </Link>
                                                <Link
                                                    href={routes.call(row.id)}
                                                    className="btn btn-quiet btn-sm"
                                                    aria-label={`Open the call for ${row.name}`}
                                                >
                                                    <Microphone size={14} weight="duotone" aria-hidden="true" />
                                                </Link>
                                                <Link
                                                    href={routes.instructor.classroom(row.id)}
                                                    className="btn btn-quiet btn-sm"
                                                    aria-label={`Open ${row.name}`}
                                                >
                                                    <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <p className="text-xs leading-relaxed text-ink-muted">
                Attendance records are created by the call. A record starts when a student&apos;s call token is issued
                and ends when the student leaves. Attendance is not entered manually on this page.
            </p>
        </>
    );
}
