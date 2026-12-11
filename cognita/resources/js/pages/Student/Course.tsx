import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Article,
    CalendarBlank,
    CheckCircle,
    Circle,
    Exam,
    LockKey,
    PlayCircle,
    Sparkle,
} from '@phosphor-icons/react';
import CourseCover from '@/components/learning/CourseCover';
import EmptyState from '@/components/ui/EmptyState';
import { csrfToken } from '@/lib/http';
import { routes } from '@/lib/routes';
import { formatMoment, pluralize } from '@/lib/utils';
import type {
    PaymentState,
    StudentCourseSessionView as SessionRow,
    StudentLessonRow as LessonRow,
    StudentSectionView as SectionRow,
} from '@/types';

/**
 * Props for the student course page.
 *
 * @property enrolled - Whether the student is enrolled in the course.
 * @property can_access - Whether the student can open the course lessons.
 * @property can_enroll - Whether the student can enrol in the course.
 * @property payment - Payment state for this course.
 * @property course - The course shown on the page.
 * @property progress - The student's course progress.
 * @property sections - Course sections with their lessons.
 * @property sessions - Live sessions for the course.
 */
interface CourseProps {
    enrolled: boolean;
    can_access: boolean;
    can_enroll: boolean;
    payment: PaymentState;
    course: {
        id: number;
        title: string;
        description: string | null;
        instructor: string | null;
        is_private: boolean;
        is_paid: boolean;
        price_label: string | null;
    };
    progress: {
        completed: number;
        total: number;
        percent: number;
        next_lesson_id: number | null;
    };
    sections: SectionRow[];
    sessions: SessionRow[];
}

/** Icons shown for each lesson type value. */
const LESSON_ICONS: Record<string, typeof PlayCircle> = {
    video: PlayCircle,
    article: Article,
    quiz: Exam,
};

/**
 * The student course page.
 *
 * This page shows the course outline, the student's progress, upcoming
 * live sessions, and enrolment or payment actions when they are needed.
 *
 * @param props.enrolled - Whether the student is enrolled in the course.
 * @param props.can_access - Whether the student can open the course lessons.
 * @param props.can_enroll - Whether the student can enrol in the course.
 * @param props.payment - Payment state for this course.
 * @param props.course - The course shown on the page.
 * @param props.progress - The student's course progress.
 * @param props.sections - Course sections with their lessons.
 * @param props.sessions - Live sessions for the course.
 * @returns The course page.
 */
export default function StudentCourse({
    enrolled,
    can_access: canAccess,
    can_enroll: canEnroll,
    payment,
    course,
    progress,
    sections,
    sessions,
}: CourseProps) {
    const locked = enrolled && !canAccess;

    return (
        <>
            <Head title={course.title} />

            <nav className="flex items-center gap-1.5 text-xs text-ink-muted" aria-label="Breadcrumb">
                <Link href={routes.student.courses} className="hover:text-ink">Courses</Link>
                <span aria-hidden="true">/</span>
                <span className="text-ink">{course.title}</span>
            </nav>

            {!enrolled || locked ? (
                <div className="rounded-xl border border-warn/30 bg-warn-soft/50 p-4 text-[13px] text-ink-muted">
                    <div className="flex items-center gap-2 font-medium text-ink">
                        <LockKey size={15} aria-hidden="true" />
                        {locked ? 'Payment required to open this course' : 'Enroll to open this course'}
                    </div>
                    <p className="mt-1.5 max-w-[72ch] leading-relaxed">
                        {locked
                            ? `Lessons unlock once your payment is confirmed. Your current status is ${payment.status_label.toLowerCase()}.`
                            : course.is_paid
                              ? `This course costs ${course.price_label ?? 'an amount'}. Enroll first, then complete the payment to unlock the lessons.`
                              : 'This course is free. Enroll once and the first lesson opens immediately.'}
                    </p>
                    {payment.payment_instructions ? (
                        <p className="mt-2 rounded-lg bg-surface/70 p-2.5 text-[12.5px]">{payment.payment_instructions}</p>
                    ) : null}
                    <div className="mt-3 flex flex-wrap gap-2">
                        {!enrolled && canEnroll ? (
                            <form method="post" action={routes.student.courseEnroll(course.id)}>
                                <input type="hidden" name="_token" value={csrfToken()} />
                                <button type="submit" className="btn btn-primary btn-sm">
                                    {course.is_paid ? 'Enroll and pay' : 'Enroll for free'}
                                    <ArrowRight size={14} weight="bold" aria-hidden="true" />
                                </button>
                            </form>
                        ) : null}
                        {locked ? (
                            <Link href={routes.student.coursePayment(course.id)} className="btn btn-primary btn-sm">
                                View payment page
                                <ArrowRight size={14} weight="bold" aria-hidden="true" />
                            </Link>
                        ) : null}
                        {payment.payment_url ? (
                            <a href={payment.payment_url} target="_blank" rel="noreferrer" className="btn btn-outline btn-sm">
                                Instructor payment link
                            </a>
                        ) : null}
                    </div>
                </div>
            ) : null}

            <div className="relative h-40 overflow-hidden rounded-2xl border border-line bg-surface-sunken sm:h-48">
                <CourseCover title={course.title} description={course.description} />
                <div
                    className="absolute inset-0 bg-gradient-to-t from-ink/50 via-transparent to-transparent"
                    aria-hidden="true"
                />
            </div>

            <header className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="min-w-0">
                    <p className="eyebrow">{course.instructor ?? 'Self-paced course'}</p>
                    <h1 className="page-title mt-1.5">{course.title}</h1>
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                        {course.is_paid ? (
                            <span className="chip chip-brand">
                                <LockKey size={12} aria-hidden="true" />
                                Paid · {course.price_label}
                            </span>
                        ) : (
                            <span className="chip chip-neutral">Free course</span>
                        )}
                        {enrolled ? <span className="chip chip-live">Enrolled</span> : null}
                        {course.is_private ? (
                            <span className="chip chip-neutral">
                                <LockKey size={12} aria-hidden="true" />
                                Private
                            </span>
                        ) : null}
                    </div>
                    <p className="page-sub mt-2 max-w-[70ch]">
                        {course.description ?? 'Work through the lessons below at your own pace.'}
                    </p>
                </div>

                {canAccess ? (
                    <div className="card p-4">
                        <div className="flex items-baseline justify-between gap-3">
                            <p className="text-[12.5px] font-medium text-ink">Your progress</p>
                            <p className="text-[13px] tabular-nums text-ink-muted">{progress.completed} / {progress.total}</p>
                        </div>
                        <div
                            className="mt-2 h-1.5 overflow-hidden rounded-full bg-surface-sunken"
                            role="progressbar"
                            aria-valuenow={progress.percent}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-label="Course completion"
                        >
                            <div className="h-full rounded-full bg-brand transition-[width]" style={{ width: `${progress.percent}%` }} />
                        </div>
                        <p className="meta mt-2">{progress.percent}% complete</p>
                        {progress.next_lesson_id !== null ? (
                            <Link href={routes.student.lesson(progress.next_lesson_id)} className="btn btn-primary mt-3 w-full justify-center">
                                {progress.completed > 0 ? 'Continue learning' : 'Start the course'}
                                <ArrowRight size={15} weight="bold" aria-hidden="true" />
                            </Link>
                        ) : progress.total > 0 ? (
                            <p className="mt-3 flex items-center justify-center gap-1.5 rounded-lg bg-brand-soft px-3 py-2 text-[13px] font-medium text-brand">
                                <CheckCircle size={15} weight="fill" aria-hidden="true" />
                                Course complete
                            </p>
                        ) : null}
                    </div>
                ) : (
                    <div className="card flex flex-col items-center gap-2 p-4 text-center">
                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-surface-sunken text-ink-soft">
                            <LockKey size={17} aria-hidden="true" />
                        </span>
                        <p className="text-[12.5px] font-medium text-ink">Course content is locked</p>
                        <p className="meta">Enrollment and payment are checked before any lesson opens.</p>
                    </div>
                )}
            </header>

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <section aria-labelledby="outline-heading" className="flex flex-col gap-4">
                    <h2 id="outline-heading" className="section-title">Course outline</h2>

                    {sections.length === 0 ? (
                        <div className="card">
                            <EmptyState
                                title="No lessons yet"
                                body="Your instructor has not published the course outline yet."
                                action={
                                    <Link href={routes.student.home} className="btn btn-outline">
                                        <ArrowLeft size={15} aria-hidden="true" />
                                        Back to my dashboard
                                    </Link>
                                }
                            />
                        </div>
                    ) : (
                        <ol className="flex flex-col gap-4">
                            {sections.map((section, index) => {
                                const completed = section.lessons.filter((lesson) => lesson.completed).length;

                                return (
                                    <li key={section.id} className="card overflow-hidden">
                                        <div className="border-b border-line px-4 py-3.5">
                                            <div className="flex items-start justify-between gap-3">
                                                <div>
                                                    <p className="eyebrow">Section {index + 1}</p>
                                                    <h3 className="mt-1 text-[15px] font-semibold">{section.title}</h3>
                                                    {section.description ? (
                                                        <p className="mt-1 max-w-[65ch] text-[13px] leading-relaxed text-ink-muted">
                                                            {section.description}
                                                        </p>
                                                    ) : null}
                                                </div>
                                                <span className="meta shrink-0">{completed}/{section.lessons.length}</span>
                                            </div>
                                        </div>

                                        <ol className="divide-y divide-line">
                                            {section.lessons.map((lesson: LessonRow) => {
                                                const Glyph = LESSON_ICONS[lesson.type] ?? Article;

                                                return (
                                                    <li key={lesson.id} className="flex items-center gap-3 px-4 py-3">
                                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted">
                                                            <Glyph size={15} aria-hidden="true" />
                                                        </span>
                                                        <div className="min-w-0 flex-1">
                                                            <p className="truncate text-[13.5px] font-medium">{lesson.title}</p>
                                                            <p className="meta mt-0.5">
                                                                {lesson.type_label}
                                                                {lesson.duration_minutes ? ` · ${lesson.duration_minutes} min` : ''}
                                                            </p>
                                                        </div>
                                                        {lesson.completed ? (
                                                            <CheckCircle size={16} weight="fill" className="shrink-0 text-live" aria-label="Completed" />
                                                        ) : lesson.unlocked ? (
                                                            <Circle size={15} className="shrink-0 text-brand" aria-label="Available" />
                                                        ) : (
                                                            <LockKey size={15} className="shrink-0 text-ink-soft" aria-label="Locked" />
                                                        )}
                                                        {lesson.unlocked ? (
                                                            <Link href={routes.student.lesson(lesson.id)} className="btn btn-quiet btn-sm">
                                                                Open
                                                                <ArrowRight size={14} aria-hidden="true" />
                                                            </Link>
                                                        ) : (
                                                            <span className="chip chip-neutral">Locked</span>
                                                        )}
                                                    </li>
                                                );
                                            })}
                                        </ol>
                                    </li>
                                );
                            })}
                        </ol>
                    )}
                </section>

                <aside className="flex flex-col gap-4">
                    <div className="card p-4">
                        <p className="eyebrow flex items-center gap-1.5">
                            <Sparkle size={13} className="text-brand" aria-hidden="true" />
                            How it works
                        </p>
                        <h2 className="section-title mt-1">One lesson at a time</h2>
                        <p className="mt-2 text-[12.5px] leading-relaxed text-ink-muted">
                            Read or watch a lesson, then pass its short check. Each check asks a few questions and needs 70% to pass.
                            Passing opens the next lesson. Incorrect answers are recorded as study notes for your AI tutor.
                        </p>
                    </div>

                    {canAccess && sessions.length > 0 ? (
                        <div className="card overflow-hidden">
                            <div className="card-head">
                                <div>
                                    <p className="eyebrow flex items-center gap-1.5">
                                        <CalendarBlank size={13} aria-hidden="true" />
                                        Live sessions
                                    </p>
                                    <h2 className="section-title mt-1">Coming up</h2>
                                </div>
                            </div>
                            <ul className="divide-y divide-line">
                                {sessions.map((session) => (
                                    <li key={session.id} className="px-4 py-3">
                                        <p className="text-[13px] font-medium">{session.title}</p>
                                        <p className="meta mt-0.5">
                                            {session.lesson ?? 'Course'} · {formatMoment(session.starts_at)}
                                        </p>
                                        <a href={routes.call(session.classroom_id)} className="btn btn-quiet btn-sm mt-2">
                                            Open class
                                            <ArrowRight size={14} aria-hidden="true" />
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : null}
                </aside>
            </div>
        </>
    );
}
