import { Head, Link, router } from '@inertiajs/react';
import { CaretLeft, CaretRight, Microphone } from '@phosphor-icons/react';
import EmptyState from '@/components/ui/EmptyState';
import DateTimePicker from '@/components/ui/DateTimePicker';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import { Field } from '@/components/ui/Field';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { Paginated } from '@/types';

type RateLevel = 'live' | 'warn' | 'danger' | 'neutral';

const CHIP_TONE: Record<RateLevel, string> = {
    live: 'chip-live',
    warn: 'chip-warn',
    danger: 'chip-danger',
    neutral: 'chip-neutral',
};

const BAR_TONE: Record<RateLevel, string> = {
    live: 'bg-live',
    warn: 'bg-warn',
    danger: 'bg-danger',
    neutral: 'bg-surface-sunken',
};

function rateLevel(rate: number | null): RateLevel {
    if (rate === null) return 'neutral';
    if (rate >= 75) return 'live';
    if (rate >= 40) return 'warn';
    return 'danger';
}

function shiftDay(date: string, delta: number): string {
    const d = new Date(`${date}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + delta);
    return d.toISOString().slice(0, 10);
}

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

interface TrendDay {
    date: string;
    label: string;
    day: string;
    present: number;
    total: number;
    rate: number | null;
}

interface Props {
    filters: { date: string };
    stats: { classes: number; students: number; present: number; absent: number; rate: number | null };
    report: {
        date: string;
        date_label: string;
        today: string;
        rows: Paginated<AttendanceRow>;
        trend: TrendDay[];
    };
}

function TrendChart({ trend, activeDate, dateLabel }: { trend: TrendDay[]; activeDate: string; dateLabel: string }) {
    return (
        <section className="card p-4" aria-labelledby="trend-heading">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="trend-heading" className="section-title">
                        Seven-day trend
                    </h2>
                    <p className="meta mt-0.5">Distinct students in a call per day, ending {dateLabel}.</p>
                </div>
                <span className="chip chip-neutral">unique students</span>
            </div>

            <div className="mt-5 flex items-end gap-2 sm:gap-3">
                {trend.map((day) => (
                    <div key={day.date} className="flex min-w-0 flex-1 flex-col items-center gap-2">
                        <span className="text-[11px] font-semibold text-ink tabular">{day.present}</span>
                        <div className="flex h-28 w-full items-end rounded-lg bg-surface-sunken/70 p-1">
                            <div
                                className={cn(
                                    'w-full rounded-md transition-[height]',
                                    day.date === activeDate ? 'bg-brand' : 'bg-brand/45',
                                )}
                                style={{ height: `${Math.max(day.present ? 6 : 2, day.rate ?? 0)}%` }}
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
    );
}

function ClassRow({ row }: { row: AttendanceRow }) {
    return (
        <tr className="row-hover">
            <td className="td">
                <Link
                    href={routes.instructor.classroom(row.id)}
                    className="font-medium text-ink hover:text-brand"
                >
                    {row.name}
                </Link>
                <span className="block text-xs text-ink-soft">{row.course ?? 'Unassigned course'}</span>
            </td>
            <td className="td tabular">{row.members}</td>
            <td className="td tabular text-ink">{row.present}</td>
            <td className="td tabular">{row.absent}</td>
            <td className="td">
                <div className="flex items-center gap-2">
                    <div className="h-1.5 w-20 overflow-hidden rounded-full bg-surface-sunken">
                        <div
                            className={cn('h-full rounded-full', BAR_TONE[rateLevel(row.rate)])}
                            style={{ width: `${row.rate ?? 0}%` }}
                        />
                    </div>
                    <span className="text-xs tabular">{row.rate === null ? '—' : `${row.rate}%`}</span>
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
                    <Link
                        href={routes.instructor.classroomAttendance(row.id, row.date)}
                        className="btn btn-outline btn-sm"
                    >
                        Register
                    </Link>
                    <Link
                        href={routes.call(row.id)}
                        className="btn btn-quiet btn-sm"
                        aria-label={`Start live class for ${row.name}`}
                    >
                        <Microphone size={14} weight="duotone" aria-hidden="true" />
                    </Link>
                </div>
            </td>
        </tr>
    );
}

export default function InstructorAttendanceOverview({ filters, stats, report }: Props) {
    function showDate(date: string): void {
        if (!date) return;
        router.get(
            routes.instructor.attendance,
            date === report.today ? {} : { date },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const isToday = filters.date === report.today;

    return (
        <>
            <Head title="Attendance" />

            <PageHeader
                eyebrow="Teaching"
                title="Attendance"
                description={`Attendance across all classes for ${report.date_label.toLowerCase()}. Open a class register for names, join times, time in class, and downloads.`}
                actions={
                    <div className="flex items-end gap-2">
                        <button
                            type="button"
                            onClick={() => showDate(shiftDay(filters.date, -1))}
                            className="btn btn-quiet btn-sm"
                            aria-label="Previous day"
                        >
                            <CaretLeft size={14} weight="bold" aria-hidden="true" />
                        </button>

                        <div className="w-[190px]">
                            <Field label="Day" htmlFor="attendance-overview-date">
                                {(id) => (
                                    <DateTimePicker
                                        id={id}
                                        value={filters.date}
                                        onChange={showDate}
                                        ariaLabel="Attendance day"
                                    />
                                )}
                            </Field>
                        </div>

                        <button
                            type="button"
                            onClick={() => showDate(shiftDay(filters.date, 1))}
                            className="btn btn-quiet btn-sm"
                            aria-label="Next day"
                            disabled={filters.date >= report.today}
                        >
                            <CaretRight size={14} weight="bold" aria-hidden="true" />
                        </button>

                        {!isToday && (
                            <Link href={routes.instructor.attendance} className="btn btn-outline btn-sm">
                                Today
                            </Link>
                        )}
                    </div>
                }
            />

            <TrendChart trend={report.trend} activeDate={report.date} dateLabel={report.date_label} />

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
                    <span className={cn('chip', CHIP_TONE[rateLevel(stats.rate)])}>
                        {stats.rate === null ? 'No data' : `${stats.rate}% attendance`}
                    </span>
                </div>

                {report.rows.total === 0 ? (
                    <EmptyState
                        title="No classes yet"
                        body="Create a class and share its key. Attendance appears here after students join a call."
                        action={
                            <Link href={routes.instructor.classrooms} className="btn btn-outline">
                                Go to classes
                            </Link>
                        }
                    />
                ) : (
                    <>
                    <div className="table-wrap hidden sm:block">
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
                                {report.rows.data.map((row) => (
                                    <ClassRow key={row.id} row={row} />
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <ul className="divide-y divide-line sm:hidden">
                        {report.rows.data.map((row) => (
                            <li key={row.id} className="px-4 py-3.5">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <Link
                                            href={routes.instructor.classroom(row.id)}
                                            className="block truncate text-[13.5px] font-medium text-ink hover:text-brand"
                                        >
                                            {row.name}
                                        </Link>
                                        <p className="meta mt-0.5 truncate">{row.course ?? 'Unassigned course'}</p>
                                    </div>
                                    {row.live ? (
                                        <span className="chip chip-live shrink-0">
                                            <span className="live-dot" aria-hidden="true" />
                                            Live
                                        </span>
                                    ) : (
                                        <span className="chip chip-neutral shrink-0">Closed</span>
                                    )}
                                </div>

                                <dl className="mt-3 grid grid-cols-4 gap-2 border-t border-line/70 pt-3 text-[12px]">
                                    <div>
                                        <dt className="text-ink-soft">Enrolled</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{row.members}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">Present</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{row.present}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">Absent</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{row.absent}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">Rate</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{row.rate === null ? '—' : `${row.rate}%`}</dd>
                                    </div>
                                </dl>

                                <div className="mt-3 flex flex-wrap gap-2">
                                    <Link
                                        href={routes.instructor.classroomAttendance(row.id, row.date)}
                                        className="btn btn-outline btn-sm min-h-9 flex-1 justify-center"
                                    >
                                        Register
                                    </Link>
                                    <Link
                                        href={routes.call(row.id)}
                                        className="btn btn-quiet btn-sm min-h-9 flex-1 justify-center"
                                        aria-label={`Start live class for ${row.name}`}
                                    >
                                        <Microphone size={14} weight="duotone" aria-hidden="true" />
                                        Start live class
                                    </Link>
                                </div>
                            </li>
                        ))}
                    </ul>
                    <Pagination paginator={report.rows} />
                    </>
                )}
            </section>

            <p className="text-xs leading-relaxed text-ink-muted">
                Records are created automatically by the call — from token issue to student leave. Attendance is not
                entered manually here.
            </p>
        </>
    );
}
