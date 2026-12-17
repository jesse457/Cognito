import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CalendarBlank, ChartBar, ClockCounterClockwise, DownloadSimple, FilePdf, Microphone, Printer, Users } from '@phosphor-icons/react';
import { useState } from 'react';
import EmptyState from '@/components/ui/EmptyState';
import DateTimePicker from '@/components/ui/DateTimePicker';
import KeyChip from '@/components/ui/KeyChip';
import { Field } from '@/components/ui/Field';
import Select from '@/components/ui/Select';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';

/**
 * One student's attendance record.
 *
 * @property id - The student ID.
 * @property name - The student's name.
 * @property display_name - Name with the school ID in the username when the class collects one.
 * @property email - The student's email address.
 * @property school_id - The school identifier recorded for this class, or null.
 * @property status - The student's attendance status.
 * @property first_joined - The time the student first joined.
 * @property last_seen - The time the student last left.
 * @property sessions - The number of sessions the student joined.
 * @property duration_seconds - Total time in class, in seconds.
 * @property duration - Total time in class, formatted for display.
 * @property sessions_attended - Aggregate view: sessions attended.
 * @property total_sessions - Aggregate view: sessions held.
 * @property rate - Aggregate view: attendance rate as a percentage, or null.
 * @property last_attended - Aggregate view: last session attended, formatted.
 */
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

/** Attendance register view: one day, one call session, or the whole class aggregate. */
type AttendanceMode = 'day' | 'session' | 'aggregate';

/** One held call session the instructor can pick for a per-session register. */
interface SessionOption {
    id: number;
    title: string;
    label: string;
    state: string;
    date: string;
    present: number;
}

/**
 * Props for the instructor attendance page for one class.
 *
 * @property classroom - The class shown on the page.
 * @property mode - The active register view.
 * @property sessions - Held call sessions available in session mode.
 * @property selectedSession - The session in session mode, or null.
 * @property report - Attendance counts and rows for the active view.
 * @property today - Today's date in YYYY-MM-DD format.
 */
interface AttendancePageProps {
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
    selectedSession?: { id: number; title: string; label: string; state: string } | null;
    report: {
        mode?: AttendanceMode;
        date: string;
        date_label: string;
        present: number;
        absent: number;
        total: number;
        total_sessions?: number | null;
        session?: { id: number; title: string; label: string; state: string } | null;
        rows: AttendanceRow[];
    };
    today: string;
}

/**
 * The attendance register for one class.
 *
 * Attendance is recorded automatically. A record starts when a student's
 * call token is issued and ends when the student leaves the call. Three
 * views are available: by day, by individual call session (printable as
 * PDF, Excel, or via the browser Print button), and an aggregate over
 * every session held so far.
 *
 * @param props.classroom - The class shown on the page.
 * @param props.mode - The active register view.
 * @param props.sessions - Held call sessions available in session mode.
 * @param props.selectedSession - The session in session mode, or null.
 * @param props.report - Attendance counts and rows for the active view.
 * @param props.today - Today's date in YYYY-MM-DD format.
 * @returns The attendance register page.
 */
export default function InstructorAttendance({ classroom, mode = 'day', sessions = [], selectedSession, report, today }: AttendancePageProps) {
    const [sessionValue, setSessionValue] = useState<string>(
        selectedSession !== null && selectedSession !== undefined ? String(selectedSession.id) : sessions[0] !== undefined ? String(sessions[0].id) : '',
    );
    const isAggregate = mode === 'aggregate';
    const isSession = mode === 'session';
    const activeSessionId = report.session?.id ?? selectedSession?.id ?? (sessionValue !== '' ? Number(sessionValue) : null);

    function showDate(date: string): void {
        if (date === '') {
            return;
        }

        router.get(
            routes.instructor.classroomAttendance(classroom.id, date),
            {},
            { preserveState: true, preserveScroll: true },
        );
    }

    function showSession(sessionId: string): void {
        setSessionValue(sessionId);

        if (sessionId === '') {
            return;
        }

        router.get(routes.instructor.classroomAttendanceSession(classroom.id, Number(sessionId)), {}, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function showAggregate(): void {
        router.get(routes.instructor.classroomAttendanceAggregate(classroom.id), {}, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function exportUrl(format: 'xlsx' | 'pdf'): string {
        if (isAggregate) {
            return routes.instructor.attendanceAggregateExport(classroom.id, format);
        }

        if (isSession && activeSessionId !== null) {
            return routes.instructor.attendanceSessionExport(classroom.id, format, activeSessionId);
        }

        return routes.instructor.attendanceExport(classroom.id, format, report.date);
    }

    const heading = isAggregate
        ? 'Aggregate attendance'
        : isSession
          ? (report.session?.label ?? selectedSession?.label ?? 'Session register')
          : report.date_label;

    const subheading = isAggregate
        ? `${pluralize(report.total_sessions ?? 0, 'session')} held · ${pluralize(report.present, 'student')} attended at least one`
        : `${pluralize(report.present, 'student')} attended, ${pluralize(report.absent, 'student')} missing.`;

    return (
        <>
            <Head title={`Attendance · ${classroom.name}`} />

            <nav className="no-print mb-4 flex flex-wrap items-center gap-2 text-sm">
                <Link href={routes.instructor.classroom(classroom.id)} className="btn btn-quiet btn-sm">
                    <ArrowLeft size={14} aria-hidden="true" />
                    {classroom.name}
                </Link>
                <span className="text-ink-soft">/</span>
                <span className="font-medium text-ink">Attendance</span>
            </nav>

            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="eyebrow">{classroom.course ?? 'Unassigned course'}</p>
                    <h1 className="page-title mt-1.5">Attendance</h1>
                    <p className="page-sub">
                        Recorded automatically while students are in the call. {isAggregate ? 'Every session held so far.' : isSession ? 'One class session.' : report.date_label}
                    </p>
                    <div className="mt-3 flex flex-wrap items-center gap-3">
                        <span className="flex items-center gap-1.5 text-xs text-ink-muted">
                            Class key
                            <KeyChip code={classroom.join_code} compact />
                        </span>
                        <span className="chip chip-neutral">
                            <Users size={13} aria-hidden="true" />
                            {pluralize(report.total, 'student')}
                        </span>
                    </div>
                </div>

                <div className="no-print flex flex-wrap gap-2">
                    <button type="button" className="btn btn-outline" onClick={() => window.print()}>
                        <Printer size={16} aria-hidden="true" />
                        Print
                    </button>
                    <a href={exportUrl('xlsx')} className="btn btn-outline">
                        <DownloadSimple size={16} aria-hidden="true" />
                        Excel
                    </a>
                    <a href={exportUrl('pdf')} className="btn btn-outline">
                        <FilePdf size={16} aria-hidden="true" />
                        PDF
                    </a>
                    <Link href={routes.call(classroom.id)} className="btn btn-primary">
                        <Microphone size={16} weight="duotone" aria-hidden="true" />
                        Open the call
                    </Link>
                </div>
            </header>

            <div className="nav-tabs no-print mt-5" role="tablist" aria-label="Attendance view">
                <button
                    type="button"
                    role="tab"
                    aria-selected={mode === 'day'}
                    className={cn('nav-tab', mode === 'day' && 'nav-tab-active')}
                    onClick={() => router.get(routes.instructor.classroomAttendance(classroom.id, report.date === '' ? today : report.date), {}, { preserveState: true, preserveScroll: true })}
                >
                    <CalendarBlank size={14} aria-hidden="true" />
                    By day
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected={mode === 'session'}
                    className={cn('nav-tab', mode === 'session' && 'nav-tab-active')}
                    onClick={() => {
                        const first = sessions[0];
                        router.get(
                            first !== undefined
                                ? routes.instructor.classroomAttendanceSession(classroom.id, activeSessionId ?? first.id)
                                : routes.instructor.classroomAttendance(classroom.id),
                            {},
                            { preserveState: true, preserveScroll: true },
                        );
                    }}
                >
                    <ClockCounterClockwise size={14} aria-hidden="true" />
                    Per session
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected={mode === 'aggregate'}
                    className={cn('nav-tab', mode === 'aggregate' && 'nav-tab-active')}
                    onClick={showAggregate}
                >
                    <ChartBar size={14} aria-hidden="true" />
                    Aggregate
                </button>
            </div>

            <section className="mt-4 grid gap-3 lg:grid-cols-[280px_1fr]" aria-label="Attendance register">
                <div className="card no-print h-fit p-4">
                    {mode === 'day' ? (
                        <>
                            <div className="flex items-start justify-between gap-3">
                                <h2 className="section-title">Day</h2>
                                <CalendarBlank size={20} className="text-ink-soft" aria-hidden="true" />
                            </div>

                            <div className="mt-3">
                                <Field label="Attendance date">
                                    {(id) => (
                                        <DateTimePicker
                                            id={id}
                                            value={report.date}
                                            onChange={(value) => showDate(value)}
                                            ariaLabel="Attendance date"
                                        />
                                    )}
                                </Field>
                            </div>
                        </>
                    ) : isSession ? (
                        <>
                            <div className="flex items-start justify-between gap-3">
                                <h2 className="section-title">Session</h2>
                                <ClockCounterClockwise size={20} className="text-ink-soft" aria-hidden="true" />
                            </div>

                            <div className="mt-3">
                                <Field label="Class session">
                                    {() => (
                                        <Select
                                            value={sessionValue}
                                            onChange={(value) => showSession(value)}
                                            options={sessions.map((session) => ({
                                                value: String(session.id),
                                                label: `${session.label} · ${pluralize(session.present, 'student')} present`,
                                            }))}
                                            placeholder={sessions.length === 0 ? 'No sessions held yet' : 'Pick a session'}
                                            disabled={sessions.length === 0}
                                            ariaLabel="Class session"
                                        />
                                    )}
                                </Field>
                            </div>

                            <p className="hint">
                                Print or download this session&apos;s register with the Print, Excel or PDF buttons above.
                            </p>
                        </>
                    ) : (
                        <>
                            <div className="flex items-start justify-between gap-3">
                                <h2 className="section-title">Aggregate</h2>
                                <ChartBar size={20} className="text-ink-soft" aria-hidden="true" />
                            </div>
                            <p className="hint">
                                Every session held for this class so far, per student: sessions attended, attendance
                                rate and total time in class.
                            </p>
                        </>
                    )}

                    <div className="mt-3 grid grid-cols-2 gap-2">
                        <div className="rounded-xl border border-line bg-surface-sunken/60 p-3">
                            <p className="text-[11px] font-semibold tracking-[0.08em] text-ink-soft uppercase">
                                {isAggregate ? 'Attended ≥1' : 'Present'}
                            </p>
                            <p className="mt-0.5 text-xl font-semibold text-ink tabular">{report.present}</p>
                        </div>
                        <div className="rounded-xl border border-line bg-surface-sunken/60 p-3">
                            <p className="text-[11px] font-semibold tracking-[0.08em] text-ink-soft uppercase">
                                {isAggregate ? 'Never attended' : 'Absent'}
                            </p>
                            <p className="mt-0.5 text-xl font-semibold text-ink tabular">{report.absent}</p>
                        </div>
                    </div>

                    {isAggregate ? (
                        <div className="mt-2 rounded-xl border border-line bg-surface-sunken/60 p-3">
                            <p className="text-[11px] font-semibold tracking-[0.08em] text-ink-soft uppercase">Sessions held</p>
                            <p className="mt-0.5 text-xl font-semibold text-ink tabular">{report.total_sessions ?? 0}</p>
                        </div>
                    ) : null}

                    <p className="hint">
                        A student counts as present once they have been in the call. Attendance is not entered
                        manually, and nothing here can be edited. The report follows the call.
                    </p>
                </div>

                <div className="card">
                    <div className="card-head">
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

                    {report.total === 0 ? (
                        <EmptyState
                            title="Nobody is enrolled yet"
                            body="Students appear here as soon as they join the class with its key."
                            action={
                                <Link href={routes.instructor.classroom(classroom.id)} className="btn btn-outline">
                                    Back to the class
                                </Link>
                            }
                        />
                    ) : isSession && sessions.length === 0 ? (
                        <EmptyState
                            title="No sessions held yet"
                            body="Once the instructor opens the room, each session gets its own printable register here."
                        />
                    ) : (
                        <div className="table-wrap">
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th className="th">Student</th>
                                        {classroom.requires_school_id ? <th className="th">{classroom.school_id_label}</th> : null}
                                        {isAggregate ? (
                                            <>
                                                <th className="th">Sessions attended</th>
                                                <th className="th">Rate</th>
                                                <th className="th">Total in class</th>
                                                <th className="th">Last attended</th>
                                            </>
                                        ) : (
                                            <>
                                                <th className="th">Status</th>
                                                <th className="th">First joined</th>
                                                <th className="th">Last seen</th>
                                                <th className="th">In class</th>
                                            </>
                                        )}
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.rows.map((row) => {
                                        const present = row.status === 'Present';

                                        return (
                                            <tr key={row.id} className="row-hover">
                                                <td className="td">
                                                    <span className="block font-medium text-ink">{row.display_name ?? row.name}</span>
                                                    <span className="block text-xs text-ink-soft">{row.email}</span>
                                                </td>
                                                {classroom.requires_school_id ? (
                                                    <td className="td tabular">{row.school_id ?? '—'}</td>
                                                ) : null}
                                                {isAggregate ? (
                                                    <>
                                                        <td className="td tabular">
                                                            {row.sessions_attended ?? 0}/{row.total_sessions ?? report.total_sessions ?? 0}
                                                        </td>
                                                        <td className="td tabular">{row.rate === null || row.rate === undefined ? '—' : `${row.rate}%`}</td>
                                                        <td className="td tabular">{row.duration}</td>
                                                        <td className="td tabular">{row.last_attended ?? '-'}</td>
                                                    </>
                                                ) : (
                                                    <>
                                                        <td className="td">
                                                            <span className={cn('chip', present ? 'chip-live' : 'chip-neutral')}>
                                                                {row.status}
                                                            </span>
                                                        </td>
                                                        <td className="td tabular">{row.first_joined ?? '-'}</td>
                                                        <td className="td tabular">{row.last_seen ?? '-'}</td>
                                                        <td className="td tabular">{row.duration}</td>
                                                    </>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </section>
        </>
    );
}
