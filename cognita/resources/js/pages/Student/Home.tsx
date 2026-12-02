import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    Books,
    CalendarCheck,
    ChalkboardTeacher,
    CheckCircle,
    ClipboardText,
    Clock,
    CreditCard,
    Key,
    LockSimple,
    Microphone,
    Play,
    PlayCircle,
} from '@phosphor-icons/react';
import type { FormEvent } from 'react';
import CourseTable from '@/components/dashboard/CourseTable';
import DashboardNotice from '@/components/dashboard/DashboardNotice';
import PerformanceCard from '@/components/dashboard/PerformanceCard';
import RingStat from '@/components/dashboard/RingStat';
import SectionCard from '@/components/dashboard/SectionCard';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import LiveChip from '@/components/ui/LiveChip';
import { routes } from '@/lib/routes';
import { cn, initialsOf, pluralize } from '@/lib/utils';
import type { EnrolledCourse, LearningView, StudentClassroom, StudySession, StudyStats } from '@/types';

interface AccountOverview {
    name: string;
    email: string;
    initials: string;
    role_label: string;
    status_label: string;
    member_since: string;
    posts: number;
    answers: number;
    groups: number;
    lessons_completed: number;
    sessions_all_time: number;
    total_posts_platform: number;
    total_members_platform: number;
}

interface StudentHomeProps {
    learning: {
        courses: Array<{
            id: number;
            title: string;
            completed: number;
            total: number;
            percent: number;
            href: string;
            next_href: string | null;
        }>;
        tasks: Array<{
            id: number;
            kind: 'lesson' | 'course' | 'call' | 'payment' | 'assignment';
            label: string;
            context: string;
            href: string;
        }>;
        stats: { courses: number; completed: number; lessons: number; percent: number };
    };
    overview: AccountOverview;
    stats: StudyStats;
    courses: EnrolledCourse[];
    classrooms: StudentClassroom[];
    recent: StudySession[];
}

const TILE_TONES = [
    'bg-orange-50 text-orange-500 dark:bg-orange-500/10 dark:text-orange-400',
    'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400',
    'bg-brand-soft text-brand',
    'bg-violet-50 text-violet-500 dark:bg-violet-500/10 dark:text-violet-400',
] as const;

const CHIP_TONES = [
    'bg-orange-50 text-orange-600 dark:bg-orange-500/10 dark:text-orange-400',
    'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400',
] as const;

const TASK_ICONS = {
    lesson: PlayCircle,
    course: Books,
    call: ChalkboardTeacher,
    payment: CreditCard,
    assignment: ClipboardText,
} as const;

/**
 * The student dashboard: what is live, what is next, and how far each course
 * has come. The class key form stays on the page because joining is the one
 * thing a student arrives here to do.
 */
export default function StudentHome({ learning, overview, stats, classrooms, recent }: StudentHomeProps) {
    const form = useForm({ key: '' });

    const live = classrooms.filter((classroom) => classroom.live);
    const completedCourses = learning.courses.filter((course) => course.percent >= 100).length;
    const firstName = overview.name.split(' ')[0] ?? overview.name;
    const timeInClass = stats.time_in_class.replace(' h ', 'h ').replace(' min', 'm');

    const upcoming = [...classrooms]
        .sort((a, b) => {
            if (a.live !== b.live) {
                return a.live ? -1 : 1;
            }

            return Number(Boolean(b.next_session)) - Number(Boolean(a.next_session));
        })
        .slice(0, 4);

    const performanceCaption =
        learning.stats.percent >= 75
            ? 'Pro learner'
            : learning.stats.percent >= 40
              ? 'On track'
              : learning.stats.percent > 0
                ? 'Getting started'
                : 'Ready to start';

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.post(routes.join, { onFinish: () => form.reset('key') });
    }

    return (
        <>
            <Head title="Home" />

            <DashboardNotice>
                {live.length > 0
                    ? `${pluralize(live.length, 'class')} live right now, ${firstName} — your room is open.`
                    : classrooms.length === 0
                      ? `Welcome, ${firstName}. Ask your instructor for a class key to join your first room.`
                      : `Great effort so far, ${firstName}! Keep up the hard work — you're ${learning.stats.percent}% through your lessons.`}
            </DashboardNotice>

            <section className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" aria-label="Key metrics">
                <PerformanceCard
                    className="md:col-span-2 lg:col-span-1"
                    title="Overall performance"
                    subtitle="Course completion rate"
                    percent={learning.stats.percent}
                    caption={performanceCaption}
                />

                <div className="card flex flex-col justify-between gap-5 p-5">
                    <RingStat
                        icon={Books}
                        tone="brand"
                        label="Total enrolled courses"
                        value={learning.stats.courses}
                        hint={`Across ${pluralize(stats.classes, 'class')}`}
                    />
                    <RingStat
                        icon={CheckCircle}
                        tone="info"
                        label="Courses completed"
                        value={learning.stats.courses > 0 ? `${completedCourses}/${learning.stats.courses}` : '0'}
                        hint="Finished end to end"
                        progress={learning.stats.courses > 0 ? (completedCourses / learning.stats.courses) * 100 : 0}
                    />
                    <RingStat
                        icon={Clock}
                        tone="pink"
                        label="Time in class"
                        value={timeInClass}
                        hint="Over the last 7 days"
                    />
                </div>

                <div className="card flex flex-col justify-between gap-5 p-5">
                    <RingStat
                        icon={CalendarCheck}
                        tone="orange"
                        label="Sessions attended"
                        value={stats.sessions}
                        hint="Over the last 30 days"
                    />
                    <RingStat
                        icon={ChalkboardTeacher}
                        tone="violet"
                        label="Classes joined"
                        value={classrooms.length}
                        hint="Each one has its own room"
                    />
                    <RingStat
                        icon={Microphone}
                        tone="brand"
                        label="Live right now"
                        value={live.length}
                        hint={live.length > 0 ? 'Join before it ends' : 'Nothing live right now'}
                        progress={classrooms.length > 0 ? (live.length / classrooms.length) * 100 : 0}
                    />
                </div>
            </section>

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="flex flex-col gap-6">
                    <SectionCard
                        title="Upcoming classes"
                        subtitle="Rooms you can enter, live classes first."
                        action={
                            <Link
                                href={routes.student.classrooms}
                                className="inline-flex items-center gap-1 text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong"
                            >
                                All classes
                                <ArrowRight size={13} weight="bold" aria-hidden="true" />
                            </Link>
                        }
                        headerClassName="pb-3"
                    >
                        {upcoming.length === 0 ? (
                            <EmptyState
                                title="No classes yet"
                                body="Type the key from your instructor in Join a class and the room appears here."
                            />
                        ) : (
                            <ul className="divide-y divide-line border-t border-line">
                                {upcoming.map((classroom, index) => {
                                    const session = classroom.next_session;
                                    const locked = classroom.payment.required && !classroom.payment.can_access;
                                    const dateLabel = classroom.live
                                        ? 'In the call now'
                                        : session
                                          ? `${session.when} · ${session.until}`
                                          : classroom.last_attended;

                                    return (
                                        <li key={classroom.id} className="flex flex-wrap items-center gap-3 px-5 py-3.5">
                                            <span
                                                className={cn(
                                                    'flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-[14px] font-semibold',
                                                    TILE_TONES[index % TILE_TONES.length],
                                                )}
                                                aria-hidden="true"
                                            >
                                                {initialsOf(classroom.name)}
                                            </span>

                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-[13.5px] font-semibold text-ink">
                                                    {classroom.name}
                                                </p>
                                                <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                                    {classroom.course === null ? null : (
                                                        <span
                                                            className={cn(
                                                                'chip',
                                                                CHIP_TONES[index % CHIP_TONES.length],
                                                            )}
                                                        >
                                                            {classroom.course}
                                                        </span>
                                                    )}
                                                    {classroom.live ? <LiveChip label="Live" /> : null}
                                                </div>
                                                <p className="meta mt-1 truncate">
                                                    {classroom.instructor ?? 'Instructor'} ·{' '}
                                                    {pluralize(classroom.members, 'member')}
                                                </p>
                                            </div>

                                            <div className="hidden min-w-[160px] text-right sm:block">
                                                <p className="flex items-center justify-end gap-1.5 text-[12px] font-medium text-ink-muted">
                                                    <span
                                                        className={cn(
                                                            'h-1.5 w-1.5 rounded-full',
                                                            classroom.live
                                                                ? 'bg-live'
                                                                : session
                                                                  ? 'bg-brand'
                                                                  : 'bg-ink-soft',
                                                        )}
                                                        aria-hidden="true"
                                                    />
                                                    {dateLabel}
                                                </p>
                                                {session?.title ? (
                                                    <p className="mt-0.5 max-w-[190px] truncate text-[11.5px] text-ink-soft">
                                                        {session.title}
                                                    </p>
                                                ) : null}
                                            </div>

                                            <Link
                                                href={locked ? (classroom.payment.payment_page_url ?? classroom.call_url) : classroom.call_url}
                                                className={cn(
                                                    'btn btn-sm shrink-0',
                                                    locked
                                                        ? 'btn-outline'
                                                        : classroom.live
                                                          ? 'btn-primary'
                                                          : 'btn-tonal',
                                                )}
                                            >
                                                {locked ? (
                                                    <LockSimple size={13} aria-hidden="true" />
                                                ) : (
                                                    <Play size={12} weight="fill" aria-hidden="true" />
                                                )}
                                                {locked ? 'Pay' : classroom.live ? 'Join' : 'Open'}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard
                        title={`Total courses (${learning.stats.courses})`}
                        subtitle="Every course you are enrolled in, and how far it has come."
                        action={
                            <Link
                                href={routes.student.courses}
                                className="inline-flex items-center gap-1 text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong"
                            >
                                All courses
                                <ArrowRight size={13} weight="bold" aria-hidden="true" />
                            </Link>
                        }
                        headerClassName="pb-3"
                    >
                        <CourseTable
                            detailLabel="Lessons"
                            rows={learning.courses.map((course) => ({
                                id: course.id,
                                title: course.title,
                                percent: course.percent,
                                detail: `${course.completed}/${course.total}`,
                                href: course.next_href ?? course.href,
                            }))}
                            empty="No courses yet. The community course library is the place to start."
                        />
                    </SectionCard>
                </div>

                <aside className="flex flex-col gap-6" aria-label="Join and next steps">
                    <SectionCard
                        title="Join a class"
                        subtitle="Use the key from your instructor."
                        bodyClassName="px-5 pb-5"
                    >
                        <form onSubmit={submit} className="flex flex-col gap-3">
                            <label className="label flex items-center gap-1.5" htmlFor="join-key">
                                <Key size={14} className="text-ink-soft" aria-hidden="true" />
                                Class key
                            </label>
                            <input
                                id="join-key"
                                name="key"
                                value={form.data.key}
                                onChange={(event) => form.setData('key', event.target.value.toUpperCase())}
                                placeholder="PHY101"
                                maxLength={12}
                                autoComplete="off"
                                spellCheck={false}
                                className="input input-key"
                                aria-invalid={Boolean(form.errors.key)}
                            />
                            {form.errors.key ? (
                                <p className="error" role="alert">
                                    {form.errors.key}
                                </p>
                            ) : null}
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={form.processing || form.data.key.trim() === ''}
                                className="w-full"
                            >
                                {form.processing ? 'Joining' : 'Join class'}
                            </Button>
                        </form>
                    </SectionCard>

                    <SectionCard
                        title="Next up"
                        subtitle="The next lesson or call in your courses."
                        action={
                            <Link
                                href={routes.student.courses}
                                className="text-[12px] font-medium text-brand transition-colors hover:text-brand-strong"
                            >
                                See all
                            </Link>
                        }
                        headerClassName="pb-3"
                    >
                        {learning.tasks.length === 0 ? (
                            <p className="border-t border-line px-5 py-4 text-[13px] leading-relaxed text-ink-muted">
                                Nothing needs attention right now.
                            </p>
                        ) : (
                            <ul className="divide-y divide-line border-t border-line">
                                {learning.tasks.slice(0, 3).map((task) => {
                                    const Icon = TASK_ICONS[task.kind] ?? PlayCircle;

                                    return (
                                        <li key={`${task.kind}-${task.id}`} className="flex items-center gap-3 px-5 py-3">
                                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-violet-50 text-violet-500 dark:bg-violet-500/10 dark:text-violet-400">
                                                <Icon size={16} weight="duotone" aria-hidden="true" />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-[13px] font-medium text-ink">{task.label}</p>
                                                <p className="truncate text-[11.5px] text-ink-soft">{task.context}</p>
                                            </div>
                                            <Link href={task.href} className="btn btn-outline-brand btn-sm shrink-0">
                                                Start
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard
                        title="Recent sessions"
                        subtitle="Recorded automatically while you are in a call."
                        headerClassName="pb-3"
                    >
                        {recent.length === 0 ? (
                            <p className="border-t border-line px-5 py-4 text-[13px] leading-relaxed text-ink-muted">
                                No sessions yet. Your first call creates the first row here.
                            </p>
                        ) : (
                            <ul className="divide-y divide-line border-t border-line">
                                {recent.slice(0, 4).map((session) => (
                                    <li key={session.id} className="flex items-center gap-3 px-5 py-3">
                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand">
                                            <Microphone size={16} weight="duotone" aria-hidden="true" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-[13px] font-medium text-ink">
                                                {session.classroom}
                                            </p>
                                            <p className="truncate text-[11.5px] text-ink-soft">{session.when}</p>
                                        </div>
                                        {session.live ? (
                                            <LiveChip label="In call" />
                                        ) : (
                                            <span className="shrink-0 text-[11.5px] text-ink-muted tabular">
                                                {session.duration}
                                            </span>
                                        )}
                                        <Link href={session.href} className="btn btn-outline-brand btn-sm shrink-0">
                                            Rejoin
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </aside>
            </div>
        </>
    );
}
