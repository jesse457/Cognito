import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarBlank,
    ChartBar,
    ClockCounterClockwise,
    DownloadSimple,
    FilePdf,
    Microphone,
    Printer,
    Users,
} from '@phosphor-icons/react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import BackLink from '@/components/ui/BackLink';
import Breadcrumbs from '@/components/ui/Breadcrumbs';
import EmptyState from '@/components/ui/EmptyState';
import DateTimePicker from '@/components/ui/DateTimePicker';
import KeyChip from '@/components/ui/KeyChip';
import Pagination from '@/components/ui/Pagination';
import { Field } from '@/components/ui/Field';
import Select from '@/components/ui/Select';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { Paginated } from '@/types';

type AttendanceMode = 'day' | 'session' | 'aggregate';

interface AttendanceRow {
    id: number;
    name: string;
    display_name?: string;
    email: string;
    school_id: string | null;
    status: string;
    first_joined?: string;
    last_seen?: string;
    sessions?: number;
    duration_seconds: number;
    duration: string;
    sessions_attended?: number;
    total_sessions?: number;
    rate?: number | null;
    last_attended?: string;
}

interface SessionOption {
    id: number;
    title: string;
    label: string;
    state: string;
    date: string;
    present: number;
}

interface SessionRef {
    id: number;
    title: string;
    label: string;
    state: string;
}

interface Props {
    classroom: {
        id: number;
        name: string;
        join_code: string;
        course: string | null;
        requires_school_id: boolean;
        school_id_label: string;
    };
    mode?: AttendanceMode;
    sessions?: SessionOption[];
    selectedSession?: SessionRef | null;
    report: {
        mode?: AttendanceMode;
        date: string;
        date_label: string;
        present: number;
        absent: number;
        total: number;
        total_sessions?: number | null;
        session?: SessionRef | null;
        rows: Paginated<AttendanceRow>;
    };
    today: string;
}

const MODES: { value: AttendanceMode; label: string; icon: typeof CalendarBlank }[] = [
    { value: 'day', label: 'By day', icon: CalendarBlank },
    { value: 'session', label: 'Per session', icon: ClockCounterClockwise },
    { value: 'aggregate', label: 'Aggregate', icon: ChartBar },
];

export default function InstructorAttendance({
    classroom,
    mode = 'day',
    sessions = [],
    selectedSession,
    report,
    today,
}: Props) {
    const isAggregate = mode === 'aggregate';
    const isSession = mode === 'session';

    const activeSessionId = report.session?.id ?? selectedSession?.id ?? sessions[0]?.id ?? null;
    const currentDate = report.date === '' ? today : report.date;

    function navigate(href: string): void {
        router.visit(href, { preserveScroll: true });
    }

    function modeHref(next: AttendanceMode): string {
        if (next === 'aggregate') {
            return routes.instructor.classroomAttendanceAggregate(classroom.id);
        }

        if (next === 'session') {
            const target = activeSessionId ?? sessions[0]?.id;

            return routes.instructor.classroomAttendanceSession(classroom.id, target ?? undefined);
        }

        return routes.instructor.classroomAttendance(classroom.id, currentDate);
    }

    const modeHrefs: Record<AttendanceMode, string> = {
        day: modeHref('day'),
        session: modeHref('session'),
        aggregate: modeHref('aggregate'),
    };

    function exportUrl(format: 'xlsx' | 'pdf'): string {
        if (isAggregate) {
            return routes.instructor.attendanceAggregateExport(classroom.id, format);
        }
        if (isSession && activeSessionId !== null) {
            return routes.instructor.attendanceSessionExport(classroom.id, format, activeSessionId);
        }
        return routes.instructor.attendanceExport(classroom.id, format, report.date);
    }

    const canExport = isAggregate || !isSession || activeSessionId !== null;

    const heading = isAggregate
        ? 'Aggregate attendance'
        : isSession
          ? (report.session?.label ?? selectedSession?.label ?? 'Session register')
          : report.date_label;

    const subheading = isAggregate
        ? `${pluralize(report.total_sessions ?? 0, 'session')} held · ${pluralize(report.present, 'student')} attended at least one`
        : `${pluralize(report.present, 'student')} attended, ${pluralize(report.absent, 'student')} missing.`;

    const stats: { label: string; value: number }[] = isAggregate
        ? [
              { label: 'Attended ≥1', value: report.present },
              { label: 'Never attended', value: report.absent },
              { label: 'Sessions held', value: report.total_sessions ?? 0 },
          ]
        : [
              { label: 'Present', value: report.present },
              { label: 'Absent', value: report.absent },
              { label: 'Enrolled', value: report.total },
          ];

    const columns = buildColumns(isAggregate, classroom.requires_school_id);

    return (
        <>
            <Head title={`Attendance · ${classroom.name}`} />

            <Breadcrumbs
                items={[
                    { label: classroom.name, href: routes.instructor.classroom(classroom.id) },
                    { label: 'Attendance' },
                ]}
            />

            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="eyebrow">{classroom.course ?? 'Unassigned course'}</p>
                    <div className="mt-1 flex flex-wrap items-center gap-2">
                        <h1 className="page-title">Attendance</h1>
                        <span className="chip chip-neutral">
                            <Users size={12} aria-hidden="true" />
                            {pluralize(report.total, 'student')}
                        </span>
                    </div>
                    <p className="page-sub mt-1">Recorded automatically while students are in the call.</p>
                    <span className="mt-2 flex items-center gap-1.5 text-xs text-ink-muted">
                        Class key
                        <KeyChip code={classroom.join_code} compact />
                    </span>
                </div>

                <div className="no-print flex flex-wrap gap-2">
                    <button type="button" className="btn btn-outline btn-sm" onClick={() => window.print()}>
                        <Printer size={14} aria-hidden="true" />
                        Print
                    </button>
                    {canExport ? (
                        <>
                            <a href={exportUrl('xlsx')} className="btn btn-outline btn-sm">
                                <DownloadSimple size={14} aria-hidden="true" />
                                Excel
                            </a>
                            <a href={exportUrl('pdf')} className="btn btn-outline btn-sm">
                                <FilePdf size={14} aria-hidden="true" />
                                PDF
                            </a>
                        </>
                    ) : null}
                    <Link href={routes.call(classroom.id)} className="btn btn-primary btn-sm">
                        <Microphone size={14} weight="duotone" aria-hidden="true" />
                        Start live class
                    </Link>
                </div>
            </header>

            <ModeTabs mode={mode} hrefs={modeHrefs} />

            <section
                id="attendance-panel"
                role="tabpanel"
                aria-label="Attendance register"
                className="card overflow-hidden"
            >
                <div className="card-head flex-wrap">
                    <div>
                        <h2 className="section-title">{heading}</h2>
                        <p className="meta mt-0.5">{subheading}</p>
                    </div>
                    <span
                        className={cn(
                            'chip',
                            report.total > 0 && report.present > 0 ? 'chip-live' : 'chip-neutral',
                        )}
                    >
                        {report.total > 0 ? `${report.present}/${report.total}` : 'No students'}
                    </span>
                </div>

                <div className="no-print flex flex-wrap items-end gap-3 border-b border-line bg-surface-sunken/25 px-4 py-3">
                    {mode === 'day' ? (
                        <div className="w-full max-w-[190px]">
                            <Field label="Attendance date" htmlFor="attendance-date">
                                {(id) => (
                                    <DateTimePicker
                                        id={id}
                                        value={report.date}
                                        onChange={(value) => {
                                            if (value) {
                                                navigate(routes.instructor.classroomAttendance(classroom.id, value));
                                            }
                                        }}
                                        ariaLabel="Attendance date"
                                    />
                                )}
                            </Field>
                        </div>
                    ) : null}

                    {isSession ? (
                        <div className="w-full max-w-[280px]">
                            <Field label="Class session" htmlFor="attendance-session">
                                {() => (
                                    <Select
                                        value={activeSessionId !== null ? String(activeSessionId) : ''}
                                        onChange={(value) => {
                                            if (value) {
                                                navigate(
                                                    routes.instructor.classroomAttendanceSession(
                                                        classroom.id,
                                                        Number(value),
                                                    ),
                                                );
                                            }
                                        }}
                                        options={sessions.map((session) => ({
                                            value: String(session.id),
                                            label: `${session.label} · ${pluralize(session.present, 'student')} present`,
                                        }))}
                                        placeholder={
                                            sessions.length === 0 ? 'No sessions held yet' : 'Pick a session'
                                        }
                                        disabled={sessions.length === 0}
                                        ariaLabel="Class session"
                                    />
                                )}
                            </Field>
                        </div>
                    ) : null}

                    <dl
                        key={mode}
                        className="flex flex-wrap items-center gap-2 motion-safe:animate-[stat-in_220ms_ease-out] sm:ml-auto"
                    >
                        {stats.map((stat) => (
                            <div
                                key={stat.label}
                                className="flex items-baseline gap-1.5 rounded-lg border border-line bg-surface px-2.5 py-1.5"
                            >
                                <dt className="text-[10.5px] font-semibold tracking-[0.06em] text-ink-soft uppercase">
                                    {stat.label}
                                </dt>
                                <dd className="text-[13px] font-semibold text-ink tabular">{stat.value}</dd>
                            </div>
                        ))}
                    </dl>
                </div>

                {report.total === 0 ? (
                    <EmptyState
                        title="Nobody is enrolled yet"
                        body="Students appear here as soon as they join the class with its key."
                        action={
                            <BackLink fallback={routes.instructor.classroom(classroom.id)} className="btn btn-outline">
                                Back to the class
                            </BackLink>
                        }
                    />
                ) : isSession && sessions.length === 0 ? (
                    <EmptyState
                        title="No sessions held yet"
                        body="Once the instructor opens the room, each session gets its own printable register here."
                    />
                ) : (
                    <>
                        <div className="table-wrap hidden sm:block">
                            <table key={mode} className="table motion-safe:animate-[table-in_220ms_ease-out]">
                                <thead>
                                    <tr>
                                        <th className="th">Student</th>
                                        {classroom.requires_school_id ? (
                                            <th className="th">{classroom.school_id_label}</th>
                                        ) : null}
                                        {columns.map((col) => (
                                            <th key={col.key} className="th">
                                                {col.header}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.rows.data.map((row) => (
                                        <tr key={row.id} className="row-hover">
                                            <td className="td">
                                                <span className="block font-medium text-ink">
                                                    {row.display_name ?? row.name}
                                                </span>
                                                <span className="block text-xs text-ink-soft">{row.email}</span>
                                            </td>
                                            {classroom.requires_school_id ? (
                                                <td className="td tabular">{row.school_id ?? '—'}</td>
                                            ) : null}
                                            {columns.map((col) => (
                                                <td key={col.key} className={cn('td', col.numeric && 'tabular')}>
                                                    {col.render(row)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="divide-y divide-line sm:hidden">
                            {report.rows.data.map((row) => (
                                <li key={row.id} className="px-4 py-3.5">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="truncate text-[13.5px] font-medium text-ink">
                                                {row.display_name ?? row.name}
                                            </p>
                                            <p className="truncate text-xs text-ink-soft">{row.email}</p>
                                            {classroom.requires_school_id ? (
                                                <p className="mt-1 text-xs text-ink-soft">
                                                    {classroom.school_id_label}: {row.school_id ?? '—'}
                                                </p>
                                            ) : null}
                                        </div>
                                        {columns[0]?.key === 'status' ? columns[0].render(row) : null}
                                    </div>
                                    <dl className="mt-3 grid grid-cols-2 gap-2 border-t border-line/70 pt-3 text-[12px]">
                                        {columns.map((col) => (
                                            <div key={col.key}>
                                                <dt className="text-ink-soft">{col.header}</dt>
                                                <dd className="mt-0.5 font-medium text-ink tabular">
                                                    {col.render(row)}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </li>
                            ))}
                        </ul>

                        <Pagination paginator={report.rows} ariaLabel="Attendance pagination" />
                    </>
                )}
            </section>

            <style>{`
                @keyframes stat-in {
                    from { opacity: 0; transform: translateY(4px); }
                    to   { opacity: 1; transform: translateY(0); }
                }
                @keyframes table-in {
                    from { opacity: 0; transform: translateY(6px); }
                    to   { opacity: 1; transform: translateY(0); }
                }
            `}</style>
        </>
    );
}

function ModeTabs({
    mode,
    hrefs,
}: {
    mode: AttendanceMode;
    hrefs: Record<AttendanceMode, string>;
}) {
    const listRef = useRef<HTMLDivElement>(null);
    const buttonRefs = useRef<Record<string, HTMLElement | null>>({});
    const [indicator, setIndicator] = useState<{ left: number; width: number }>({ left: 0, width: 0 });

    function measure(): void {
        const button = buttonRefs.current[mode];
        const list = listRef.current;
        if (!button || !list) return;

        const buttonRect = button.getBoundingClientRect();
        const listRect = list.getBoundingClientRect();
        setIndicator({
            left: buttonRect.left - listRect.left,
            width: buttonRect.width,
        });
    }

    useLayoutEffect(() => {
        measure();
    }, [mode]);

    useEffect(() => {
        if (typeof ResizeObserver === 'undefined') return;
        const observer = new ResizeObserver(measure);
        if (listRef.current) observer.observe(listRef.current);
        return () => observer.disconnect();
    }, [mode]);

    return (
        <div
            ref={listRef}
            role="tablist"
            aria-label="Attendance view"
            className="no-print relative inline-flex max-w-full self-start rounded-xl border border-line bg-surface-sunken/70 p-1"
        >
            <span
                aria-hidden="true"
                className="pointer-events-none absolute top-1 bottom-1 rounded-lg bg-surface shadow-sm ring-1 ring-line transition-all duration-200 ease-out motion-reduce:transition-none"
                style={{ left: indicator.left, width: indicator.width }}
            />

            {MODES.map(({ value, label, icon: Icon }) => {
                const selected = mode === value;
                return (
                    <Link
                        key={value}
                        href={hrefs[value]}
                        ref={(el) => {
                            buttonRefs.current[value] = el instanceof HTMLElement ? el : null;
                        }}
                        id={`attendance-tab-${value}`}
                        role="tab"
                        aria-selected={selected}
                        aria-controls="attendance-panel"
                        preserveScroll
                        className={cn(
                            'relative z-10 inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-[13px] font-medium whitespace-nowrap transition-colors',
                            selected ? 'text-ink' : 'text-ink-soft hover:text-ink',
                        )}
                    >
                        <Icon size={14} aria-hidden="true" />
                        {label}
                    </Link>
                );
            })}
        </div>
    );
}

interface Column {
    key: string;
    header: string;
    numeric?: boolean;
    render: (row: AttendanceRow) => React.ReactNode;
}

function buildColumns(isAggregate: boolean, requiresSchoolId: boolean): Column[] {
    if (isAggregate) {
        return [
            {
                key: 'attended',
                header: 'Sessions attended',
                numeric: true,
                render: (row) => `${row.sessions_attended ?? 0}/${row.total_sessions ?? 0}`,
            },
            {
                key: 'rate',
                header: 'Rate',
                numeric: true,
                render: (row) => (row.rate === null || row.rate === undefined ? '—' : `${row.rate}%`),
            },
            {
                key: 'duration',
                header: 'Total in class',
                numeric: true,
                render: (row) => row.duration,
            },
            {
                key: 'last',
                header: 'Last attended',
                numeric: true,
                render: (row) => row.last_attended ?? '-',
            },
        ];
    }

    return [
        {
            key: 'status',
            header: 'Status',
            render: (row) => (
                <span className={cn('chip', row.status === 'Present' ? 'chip-live' : 'chip-neutral')}>
                    {row.status}
                </span>
            ),
        },
        {
            key: 'first',
            header: 'First joined',
            numeric: true,
            render: (row) => row.first_joined ?? '-',
        },
        {
            key: 'last',
            header: 'Last seen',
            numeric: true,
            render: (row) => row.last_seen ?? '-',
        },
        {
            key: 'duration',
            header: 'In class',
            numeric: true,
            render: (row) => row.duration,
        },
    ];
}
