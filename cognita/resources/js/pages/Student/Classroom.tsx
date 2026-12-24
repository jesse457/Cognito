import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CalendarCheck,
    CheckCircle,
    ClipboardText,
    Clock,
    FilePdf,
    LockSimple,
    Microphone,
    Users,
} from '@phosphor-icons/react';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import KeyChip from '@/components/ui/KeyChip';
import LiveChip from '@/components/ui/LiveChip';
import Stat from '@/components/ui/Stat';
import Breadcrumbs from '@/components/ui/Breadcrumbs';
import { routes } from '@/lib/routes';
import { cn, formatBytes, formatMoment, formatUntil, pluralize } from '@/lib/utils';
import type { ClassSession, PaymentState, SessionState } from '@/types';

/**
 * An assignment shown on the student classroom page.
 *
 * @property id - The assignment ID.
 * @property title - The assignment title.
 * @property description - The assignment description, or null if there is none.
 * @property classroom - The class name, or null for course-wide work.
 * @property course - The course name, or null.
 * @property due_at - The due date, or null if there is no due date.
 * @property file_name - The attached brief file name, or null.
 * @property status - The submission status, or null if not submitted.
 * @property grade - The grade awarded, or null if not graded.
 * @property overdue - Whether the due date has passed without a graded submission.
 * @property max_points - The maximum mark for the assignment.
 * @property url - The URL of the assignment page.
 */
interface AssignmentRow {
    id: number;
    title: string;
    description: string | null;
    classroom: string | null;
    course: string | null;
    due_at: string | null;
    file_name: string | null;
    status: string | null;
    grade: number | null;
    overdue: boolean;
    max_points: number;
    url: string;
}

/**
 * Props for the student classroom page.
 *
 * @property assignments - Assignments set for this class.
 * @property classroom - The class shown on the page.
 * @property summary - The student's attendance totals for this class.
 * @property recent - Recent calls the student joined in this class.
 * @property materials - PDF files attached to this class.
 * @property session_state - The state of the current session for this class.
 * @property sessions - Sessions scheduled for this class.
 * @property payment - Whether the live room is unlocked for this student.
 */
interface ClassDetailProps {
    assignments: AssignmentRow[];
    classroom: {
        id: number;
        name: string;
        join_code: string;
        course: string | null;
        instructor: string | null;
        members: number;
        live: boolean;
        class_days: number;
    };
    summary: {
        sessions: number;
        seconds: number;
        days: number;
        last_on: string | null;
        time_in_class: string;
        last_attended: string;
    };
    recent: Array<{ id: number; when: string; duration: string; live: boolean }>;
    materials: Array<{ id: number; name: string; pages: number; size: number; added: string }>;
    /** The state of the session this class is in: live, waiting, passed or none. */
    session_state: SessionState;
    sessions: ClassSession[];
    /** Whether the live room is unlocked for this student. */
    payment: PaymentState;
}

/** Text shown for each session state. */
const SESSION_COPY: Record<SessionState, string> = {
    live: 'The room is open right now.',
    waiting: 'A session is scheduled. You can enter when it starts.',
    passed: 'The last session has ended. A finished session cannot be rejoined.',
    none: 'Your instructor has not announced a session for this class yet.',
};

/**
 * Returns the date and time label for a session.
 *
 * @param session - The session to label.
 * @returns The formatted session time.
 */
const sessionLabel = (session: ClassSession): string =>
    [formatMoment(session.starts_at) ?? session.when, session.state === 'waiting' ? formatUntil(session.starts_at) : null]
        .filter(Boolean)
        .join(' · ');

/**
 * Returns the chip class and label for an assignment status.
 *
 * @param assignment - The assignment to label.
 * @returns The chip class and status label.
 */
const assignmentStatus = (assignment: AssignmentRow): { chip: string; label: string } => {
    if (assignment.status === 'graded') {
        return { chip: 'chip-live', label: `Graded · ${assignment.grade}/${assignment.max_points}` };
    }

    if (assignment.status === 'submitted') {
        return { chip: 'chip-brand', label: 'Submitted' };
    }

    if (assignment.overdue) {
        return { chip: 'chip-danger', label: 'Overdue' };
    }

    return { chip: 'chip-neutral', label: 'To do' };
};

/**
 * The student classroom page for one class.
 *
 * This page shows sessions, assignments, class materials, class
 * information, and the student's attendance in this class. It also shows
 * whether the live room is open and whether payment is required.
 *
 * @param props.classroom - The class shown on the page.
 * @param props.summary - The student's attendance totals for this class.
 * @param props.recent - Recent calls the student joined in this class.
 * @param props.materials - PDF files attached to this class.
 * @param props.session_state - The state of the current session for this class.
 * @param props.sessions - Sessions scheduled for this class.
 * @param props.assignments - Assignments set for this class.
 * @param props.payment - Whether the live room is unlocked for this student.
 * @returns The classroom page.
 */
export default function StudentClassroom({
    classroom,
    summary,
    recent,
    materials,
    session_state,
    sessions,
    assignments,
    payment,
}: ClassDetailProps) {
    const locked = payment.required && !payment.can_access;
    const joinLabel = locked
        ? 'Pay to join'
        : session_state === 'live'
          ? 'Join the call'
          : session_state === 'waiting'
            ? 'Enter waiting room'
            : session_state === 'passed'
              ? 'Session ended'
              : 'No session yet';
    const canJoin = !locked && (session_state === 'live' || session_state === 'waiting');

    return (
        <>
            <Head title={classroom.name} />

            <div className="flex flex-col gap-6 pb-28 md:pb-0">
                <Breadcrumbs
                    items={[
                        { label: 'My classes', href: routes.student.classrooms },
                        { label: classroom.name },
                    ]}
                />

                <header className="flex flex-col gap-4 md:flex-row md:flex-wrap md:items-start md:justify-between">
                    <div className="min-w-0">
                        <p className="eyebrow">{classroom.course ?? 'Class'}</p>
                        <h1 className="page-title mt-1.5 break-words">{classroom.name}</h1>

                        <div className="mobile-chip-scroll no-scrollbar mt-3">
                            {classroom.instructor ? (
                                <span className="chip chip-neutral">
                                    <Users size={13} aria-hidden="true" />
                                    {classroom.instructor}
                                </span>
                            ) : null}
                            <span className="chip chip-neutral">
                                <Users size={13} aria-hidden="true" />
                                {pluralize(classroom.members, 'classmate')}
                            </span>
                            {classroom.live ? <LiveChip label="Live now" /> : null}
                            {payment.required ? (
                                payment.can_access ? (
                                    <span className="chip chip-live">Paid · room unlocked</span>
                                ) : (
                                    <span className="chip chip-brand">
                                        <LockSimple size={13} aria-hidden="true" />
                                        {payment.price_label ?? 'Payment'} due
                                    </span>
                                )
                            ) : null}
                        </div>
                    </div>

                    <div className="hidden flex-wrap gap-2 md:flex">
                        <Link href={routes.student.classrooms} className="btn btn-outline">
                            All classes
                        </Link>
                        <Link
                            href={locked && payment.course_id !== null ? routes.student.coursePayment(payment.course_id) : routes.call(classroom.id)}
                            className={cn('btn', canJoin ? 'btn-primary' : 'btn-outline')}
                        >
                            <Microphone size={16} aria-hidden="true" />
                            {joinLabel}
                        </Link>
                    </div>
                </header>

            {locked ? (
                <section className="card border-brand/30 bg-brand-soft/25 p-4" aria-labelledby="payment-heading">
                    <div className="flex items-start gap-3">
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand">
                            <LockSimple size={18} aria-hidden="true" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <h2 id="payment-heading" className="section-title">
                                The live room is locked
                            </h2>
                            <p className="mt-1 text-[13px] leading-relaxed text-ink-muted">
                                This is a paid course. The class key gets you into the class, but the live room opens
                                only after your instructor confirms your payment of{' '}
                                <span className="font-semibold text-ink">{payment.price_label}</span>.
                            </p>
                            {payment.payment_instructions ? (
                                <p className="mt-2 whitespace-pre-line text-[12.5px] leading-relaxed text-ink-muted">
                                    {payment.payment_instructions}
                                </p>
                            ) : null}
                            {payment.status === 'pending' ? (
                                <p className="mt-2 text-[12.5px] font-medium text-brand">
                                    Payment submitted. Waiting for your instructor to confirm it.
                                </p>
                            ) : null}

                            <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                                {payment.can_checkout && payment.course_id !== null ? (
                                    <Button
                                        size="sm"
                                        className="w-full min-h-11 sm:min-h-0 sm:w-auto"
                                        onClick={() => router.post(routes.student.courseCheckout(payment.course_id!), {}, { preserveScroll: true })}
                                    >
                                        Pay {payment.price_label} by card
                                        <ArrowRight size={14} weight="bold" aria-hidden="true" />
                                    </Button>
                                ) : null}
                                {payment.payment_url ? (
                                    <a
                                        href={payment.payment_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="btn btn-outline w-full min-h-11 sm:min-h-0 sm:w-auto"
                                    >
                                        Pay via payment link
                                        <ArrowRight size={14} weight="bold" aria-hidden="true" />
                                    </a>
                                ) : null}
                                {payment.course_id !== null && payment.status !== 'pending' ? (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="w-full min-h-11 sm:min-h-0 sm:w-auto"
                                        onClick={() => router.post(routes.student.coursePaymentSubmit(payment.course_id!), {}, { preserveScroll: true })}
                                    >
                                        I have paid
                                    </Button>
                                ) : null}
                            </div>
                        </div>
                    </div>
                </section>
            ) : null}

            <section aria-label="Your attendance summary" className="kpi-row grid-cols-2 xl:grid-cols-4">
                <Stat label="Sessions" value={summary.sessions} hint="Calls you joined." icon={Microphone} />
                <Stat label="Time in class" value={summary.time_in_class} hint="Across all calls." icon={Clock} />
                <Stat label="Days attended" value={summary.days} hint="Days with a call." icon={CalendarCheck} />
                <Stat label="Classmates" value={classroom.members} hint="Students in this class." icon={Users} />
            </section>

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="flex flex-col gap-6">
                    <section className="card" aria-labelledby="sessions-heading">
                        <div className="card-head">
                            <div>
                                <h2 id="sessions-heading" className="section-title">
                                    Sessions
                                </h2>
                                <p className="meta mt-0.5">{SESSION_COPY[session_state]}</p>
                            </div>
                            <span className="chip chip-neutral">{pluralize(sessions.length, 'session')}</span>
                        </div>

                        {sessions.length === 0 ? (
                            <EmptyState
                                title="No sessions yet"
                                body="Sessions appear here as soon as your instructor announces them."
                            />
                        ) : (
                            <ul className="divide-y divide-line">
                                {sessions.map((session) => (
                                    <li
                                        key={session.id}
                                        className="flex flex-wrap items-start gap-x-3 gap-y-2 px-4 py-3 sm:flex-nowrap sm:items-center"
                                    >
                                        <span
                                            className={cn(
                                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-full',
                                                session.state === 'live'
                                                    ? 'bg-live-soft text-live'
                                                    : 'bg-surface-sunken text-ink-muted',
                                            )}
                                        >
                                            <Microphone size={16} weight="duotone" aria-hidden="true" />
                                        </span>

                                        <div className="min-w-0 flex-1">
                                            <p className="line-clamp-2 text-[13.5px] font-medium text-ink sm:truncate">
                                                {session.title ?? 'Class session'}
                                            </p>
                                            <p className="meta mt-0.5">{sessionLabel(session)}</p>
                                            {session.description ? (
                                                <p className="mt-1 max-w-[70ch] text-[12.5px] leading-relaxed text-ink-muted">
                                                    {session.description}
                                                </p>
                                            ) : null}
                                            {session.materials.length > 0 ? (
                                                <ul className="mt-1.5 flex flex-wrap gap-2">
                                                    {session.materials.map((material) => (
                                                        <li key={material.id} className="min-w-0 max-w-full">
                                                            <a
                                                                href={routes.boardDocumentShow(material.classroom_id, material.id)}
                                                                className="chip chip-neutral max-w-full transition hover:border-brand hover:text-brand"
                                                                title={`Download ${material.name} (${formatBytes(material.size)})`}
                                                            >
                                                                <FilePdf size={13} className="shrink-0" aria-hidden="true" />
                                                                <span className="truncate">{material.name}</span>
                                                            </a>
                                                        </li>
                                                    ))}
                                                </ul>
                                            ) : null}
                                        </div>

                                        <div className="flex w-full items-center justify-end gap-2 pl-12 sm:w-auto sm:shrink-0 sm:pl-0">
                                            {session.state === 'live' ? (
                                                <LiveChip label="Live" />
                                            ) : session.state === 'waiting' ? (
                                                <span className="chip chip-brand">Scheduled</span>
                                            ) : (
                                                <span className="chip chip-neutral">Ended</span>
                                            )}

                                            {session.state === 'live' || session.state === 'waiting' ? (
                                                <Link href={routes.call(classroom.id)} className="btn btn-primary btn-sm shrink-0 min-h-10 sm:min-h-0">
                                                    {session.state === 'live' ? 'Join' : 'Enter'}
                                                </Link>
                                            ) : null}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="card" aria-labelledby="assignments-heading">
                        <div className="card-head">
                            <div>
                                <h2 id="assignments-heading" className="section-title">
                                    Assignments
                                </h2>
                                <p className="meta mt-0.5">This lists work set for this class.</p>
                            </div>
                            <Link href={routes.student.assignments} className="btn btn-quiet btn-sm">
                                All assignments
                                <ArrowRight size={13} weight="bold" aria-hidden="true" />
                            </Link>
                        </div>

                        {assignments.length === 0 ? (
                            <EmptyState
                                title="No assignments yet"
                                body="Assignments appear here as soon as your instructor sets them."
                            />
                        ) : (
                            <ul className="divide-y divide-line">
                                {assignments.map((assignment) => {
                                    const status = assignmentStatus(assignment);

                                    return (
                                        <li
                                            key={assignment.id}
                                            className="flex flex-wrap items-start gap-x-3 gap-y-2 px-4 py-3 sm:flex-nowrap sm:items-center"
                                        >
                                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted">
                                                {assignment.status === 'graded' ? (
                                                    <CheckCircle size={16} weight="fill" aria-hidden="true" />
                                                ) : (
                                                    <ClipboardText size={16} weight="duotone" aria-hidden="true" />
                                                )}
                                            </span>

                                            <div className="min-w-0 flex-1">
                                                <Link
                                                    href={routes.student.assignment(assignment.id)}
                                                    className="block line-clamp-2 text-[13.5px] font-medium text-ink hover:text-brand sm:truncate"
                                                >
                                                    {assignment.title}
                                                </Link>
                                                <p className="meta mt-0.5">
                                                    {assignment.due_at
                                                        ? `Due ${formatMoment(assignment.due_at)}`
                                                        : 'No due date'}
                                                </p>
                                                {assignment.file_name ? (
                                                    <span className="chip chip-neutral mt-1.5 max-w-full">
                                                        <FilePdf size={13} className="shrink-0" aria-hidden="true" />
                                                        <span className="truncate">{assignment.file_name}</span>
                                                    </span>
                                                ) : null}
                                            </div>

                                            <div className="flex w-full items-center justify-end pl-12 sm:w-auto sm:shrink-0 sm:pl-0">
                                                <span className={cn('chip', status.chip)}>{status.label}</span>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>

                    <section className="card" aria-labelledby="materials-heading">
                        <div className="card-head">
                            <div>
                                <h2 id="materials-heading" className="section-title">
                                    Class materials
                                </h2>
                                <p className="meta mt-0.5">These PDFs were attached to this class by your instructor.</p>
                            </div>
                            <span className="chip chip-neutral">{pluralize(materials.length, 'file')}</span>
                        </div>

                        {materials.length === 0 ? (
                            <EmptyState
                                title="No materials yet"
                                body="When your instructor presents a PDF in class, it is kept in this library so you can open it later."
                            />
                        ) : (
                            <ul className="divide-y divide-line">
                                {materials.map((material) => (
                                    <li key={material.id} className="flex items-center gap-3 px-4 py-3">
                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-danger-soft text-danger">
                                            <FilePdf size={16} weight="duotone" aria-hidden="true" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <a
                                                href={routes.boardDocumentShow(classroom.id, material.id)}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="block truncate text-sm font-medium text-ink hover:text-brand"
                                            >
                                                {material.name}
                                            </a>
                                            <p className="text-xs text-ink-muted">
                                                {pluralize(material.pages, 'page')} · {formatBytes(material.size)} · added{' '}
                                                {material.added}
                                            </p>
                                        </div>
                                        <a
                                            href={routes.boardDocumentShow(classroom.id, material.id)}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="btn btn-quiet btn-sm min-h-10 shrink-0 sm:min-h-0"
                                        >
                                            Open
                                            <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                <aside className="flex flex-col gap-4 lg:sticky lg:top-24" aria-label="Class information">
                    <section className="card p-4">
                        <h2 className="section-title">About this class</h2>
                        <dl className="mt-3 flex flex-col gap-2.5 text-sm">
                            <div className="flex items-start justify-between gap-3">
                                <dt className="text-ink-muted">Instructor</dt>
                                <dd className="min-w-0 text-right font-medium break-words text-ink">{classroom.instructor ?? '—'}</dd>
                            </div>
                            <div className="flex items-start justify-between gap-3">
                                <dt className="text-ink-muted">Course</dt>
                                <dd className="text-right font-medium text-ink">{classroom.course ?? 'No course'}</dd>
                            </div>
                            <div className="flex items-start justify-between gap-3">
                                <dt className="text-ink-muted">Class size</dt>
                                <dd className="text-right font-medium text-ink tabular">{classroom.members}</dd>
                            </div>
                            <div className="flex items-start justify-between gap-3">
                                <dt className="text-ink-muted">Last attended</dt>
                                <dd className="text-right font-medium text-ink">{summary.last_attended}</dd>
                            </div>
                        </dl>

                        <div className="mt-4 border-t border-line pt-4">
                            <p className="meta">Class key</p>
                            <div className="mt-1.5">
                                <KeyChip code={classroom.join_code} />
                            </div>
                            <p className="hint">Share this only with classmates. Your instructor can rotate it.</p>
                        </div>
                    </section>

                    <section className="card" aria-labelledby="recent-heading">
                        <div className="flex items-center justify-between gap-2 border-b border-line px-4 py-3">
                            <div>
                                <h2 id="recent-heading" className="section-title">
                                    Your attendance
                                </h2>
                                <p className="meta mt-0.5">{summary.last_attended}</p>
                            </div>
                            <span className="chip chip-neutral">{pluralize(summary.sessions, 'session')}</span>
                        </div>

                        {recent.length === 0 ? (
                            <div className="px-4 py-4">
                                <p className="text-[12.5px] leading-relaxed text-ink-muted">
                                    Your attendance is recorded automatically when you join this class call.
                                </p>
                                <Link href={routes.call(classroom.id)} className="btn btn-primary mt-3 min-h-11 w-full sm:min-h-0 sm:w-auto">
                                    Start live class
                                </Link>
                            </div>
                        ) : (
                            <ul className="divide-y divide-line">
                                {recent.map((session) => (
                                    <li key={session.id} className="flex items-center gap-3 px-4 py-2.5">
                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted">
                                            <Microphone size={15} weight="duotone" aria-hidden="true" />
                                        </span>
                                        <p className="min-w-0 flex-1 truncate text-sm font-medium text-ink tabular">
                                            {session.when}
                                        </p>
                                        {session.live ? (
                                            <LiveChip label="In the call" />
                                        ) : (
                                            <span className="text-xs text-ink-muted tabular">{session.duration}</span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </aside>
            </div>
            </div>

            <nav className="mobile-dock" aria-label="Class actions">
                <Link href={routes.student.classrooms} className="mobile-dock-action">
                    <ArrowLeft size={19} aria-hidden="true" />
                    <span>Classes</span>
                </Link>
                <Link
                    href={locked && payment.course_id !== null ? routes.student.coursePayment(payment.course_id) : routes.call(classroom.id)}
                    className="mobile-dock-primary"
                >
                    <Microphone size={17} aria-hidden="true" />
                    {joinLabel}
                </Link>
            </nav>
        </>
    );
}
