import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, CalendarCheck, ClipboardText, Play, Plus } from '@phosphor-icons/react';
import { useState } from 'react';
import NewClassModal from '@/components/instructor/NewClassModal';
import CourseTable from '@/components/dashboard/CourseTable';
import DashboardNotice from '@/components/dashboard/DashboardNotice';
import SectionCard from '@/components/dashboard/SectionCard';
import ActivityFeed from '@/components/ui/ActivityFeed';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import KeyChip from '@/components/ui/KeyChip';
import LiveChip from '@/components/ui/LiveChip';
import Pagination from '@/components/ui/Pagination';
import Stat from '@/components/ui/Stat';
import { routes } from '@/lib/routes';
import { cn, initialsOf, pluralize } from '@/lib/utils';
import type {
    ActivityEntry,
    LearningView,
    Paginated,
    SharedProps,
    TeachingClassroom,
    TeachingCourse,
    TeachingStats,
} from '@/types';

/**
 * Props for the instructor dashboard page.
 *
 * @property learning - Student learning progress for the instructor's courses.
 * @property stats - Teaching totals for classes, students, rooms, and time taught.
 * @property courses - Courses taught by the instructor.
 * @property classrooms - Classes taught by the instructor.
 * @property activity - Recent activity entries.
 */
interface InstructorDashboardProps {
    learning: LearningView;
    stats: TeachingStats;
    courses: Paginated<TeachingCourse>;
    course_options: TeachingCourse[];
    classrooms: TeachingClassroom[];
    activity: ActivityEntry[];
}

/**
 * The instructor dashboard page.
 *
 * This page shows live rooms first, then the instructor's classes and
 * courses, with the recent activity feed beside them.
 *
 * @param props.learning - Student learning progress for the instructor's courses.
 * @param props.stats - Teaching totals shown on the page.
 * @param props.courses - Courses taught by the instructor.
 * @param props.classrooms - Classes taught by the instructor.
 * @param props.activity - Recent activity entries.
 * @returns The instructor dashboard.
 */
export default function InstructorDashboard({ learning, stats, courses, course_options, classrooms, activity }: InstructorDashboardProps) {
    const [creating, setCreating] = useState(false);
    const user = usePage<SharedProps>().props.auth.user;
    const firstName = user?.name.split(' ')[0] ?? 'there';

    const live = classrooms.filter((classroom) => classroom.live);
    const nextClass = live[0] ?? classrooms[0] ?? null;
    const percentById = new Map(learning.courses.data.map((course) => [course.id, course.percent]));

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
            ? 'Mentor'
            : learning.stats.percent >= 40
              ? 'On track'
              : learning.stats.percent > 0
                ? 'Building'
                : 'Ready to teach';

    const minutesLabel =
        stats.minutes_taught_this_week >= 60
            ? `${Math.floor(stats.minutes_taught_this_week / 60)}h ${stats.minutes_taught_this_week % 60}m`
            : `${stats.minutes_taught_this_week} min`;

    // Work waiting on the instructor, most urgent first. This replaces a
    // static shortcuts list: the sidebar and Cmd+K already cover navigation.
    const attention = [
        ...(stats.assignments_to_grade > 0
            ? [
                  {
                      icon: ClipboardText,
                      label: `Grade ${pluralize(stats.assignments_to_grade, 'submitted answer')}`,
                      href: routes.instructor.assignments,
                  },
              ]
            : []),
        ...(nextClass !== null && nextClass.live
            ? [{ icon: Play, label: `Join ${nextClass.name} now`, href: routes.call(nextClass.id) }]
            : []),
        ...(nextClass !== null && !nextClass.live && nextClass.next_session
            ? [
                  {
                      icon: CalendarCheck,
                      label: `${nextClass.name} · ${nextClass.next_session.when}`,
                      href: routes.instructor.classroom(nextClass.id),
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title="Teaching" />

            <DashboardNotice>
                {live.length > 0
                    ? `Hello, ${firstName}. ${pluralize(live.length, 'room')} ${live.length === 1 ? 'is' : 'are'} open right now.`
                    : stats.classes === 0
                      ? `Hello, ${firstName}. Create your first class and share its key with your students.`
                      : `Hello, ${firstName}. You have ${pluralize(stats.students, 'student')} in ${pluralize(stats.classes, 'class')}. No room is open right now.`}
            </DashboardNotice>

            <section aria-label="Key metrics">
                <div className="kpi-row grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label="Live now"
                        value={stats.live_classes}
                        tone={stats.live_classes > 0 ? 'live' : 'neutral'}
                        hint={
                            live.length > 0
                                ? `${pluralize(live.length, 'room')} open right now`
                                : `No room open · ${minutesLabel} taught this week`
                        }
                        href={routes.instructor.classrooms}
                    />
                    <Stat
                        label="Waiting to grade"
                        value={stats.assignments_to_grade}
                        hint={
                            stats.assignments_to_grade === 0
                                ? 'Nothing is waiting to be graded.'
                                : `${pluralize(stats.assignments_to_grade, 'answer')} submitted`
                        }
                        href={routes.instructor.assignments}
                    />
                    <Stat
                        label="Students"
                        value={stats.students}
                        hint={`Across ${pluralize(stats.classes, 'class')} · ${stats.new_students_this_week} new this week`}
                        href={routes.instructor.students}
                    />
                    <Stat
                        label="Course completion"
                        value={`${learning.stats.percent}%`}
                        progress={learning.stats.percent}
                        hint={performanceCaption}
                        href={routes.instructor.courses}
                    />
                </div>
            </section>

            <div className="grid min-w-0 grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="flex min-w-0 flex-col gap-6">
                    <SectionCard
                        title="Your classes"
                        subtitle="Live rooms are listed first. The rest of your timetable follows."
                        action={
                            <div className="flex max-w-full flex-wrap items-center justify-end gap-2">
                                <Link
                                    href={routes.instructor.classrooms}
                                    className="inline-flex items-center gap-1 whitespace-nowrap text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong"
                                >
                                    All classes
                                    <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                </Link>
                                <Button variant="primary" size="sm" onClick={() => setCreating(true)}>
                                    <Plus size={14} weight="bold" aria-hidden="true" />
                                    New
                                </Button>
                            </div>
                        }
                        headerClassName="pb-3"
                    >
                        {upcoming.length === 0 ? (
                            <EmptyState
                                title="No classes yet"
                                body="Create a class, read out its key, and students can join the room from their own dashboard."
                                action={
                                    <Button variant="primary" onClick={() => setCreating(true)}>
                                        <Plus size={16} weight="bold" aria-hidden="true" />
                                        Create your first class
                                    </Button>
                                }
                            />
                        ) : (
                            <ul className="divide-y divide-line border-t border-line">
                                {upcoming.map((classroom) => {
                                    const session = classroom.next_session;
                                    const dateLabel = classroom.live
                                        ? 'Room is open'
                                        : session
                                          ? `${session.when} · ${session.until}`
                                          : classroom.last_session;

                                    return (
                                        <li key={classroom.id} className="flex items-center gap-3 px-4 py-3.5 sm:px-5">
                                            <span
                                                className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-surface-sunken text-[14px] font-semibold text-ink/70"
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
                                                        <span className="chip chip-neutral">{classroom.course}</span>
                                                    )}
                                                    {classroom.live ? <LiveChip label="Live" /> : null}
                                                </div>
                                                <p className="meta mt-1 truncate">
                                                    {pluralize(classroom.members, 'student')} · {classroom.last_session}
                                                </p>
                                            </div>

                                            <div className="hidden xl:block">
                                                <KeyChip code={classroom.join_code} compact />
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
                                                href={routes.call(classroom.id)}
                                                className={cn(
                                                    'btn btn-sm shrink-0',
                                                    classroom.live ? 'btn-primary' : 'btn-tonal',
                                                )}
                                            >
                                                <Play size={12} weight="fill" aria-hidden="true" />
                                                {classroom.live ? 'Join' : 'Start'}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard
                        title={`Your courses (${courses.total})`}
                        subtitle="How far your enrolled students have progressed through each course."
                        action={
                            <Link
                                href={routes.instructor.courses}
                                className="inline-flex items-center gap-1 text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong"
                            >
                                Edit courses
                                <ArrowRight size={13} weight="bold" aria-hidden="true" />
                            </Link>
                        }
                        headerClassName="pb-3"
                    >
                        <CourseTable
                            detailLabel="Students"
                            rows={courses.data.map((course) => ({
                                id: course.id,
                                title: course.title,
                                subtitle: course.is_paid
                                    ? `Paid · ${course.price_label ?? ''}`
                                    : 'Free course',
                                percent: percentById.get(course.id) ?? 0,
                                detail: pluralize(course.students, 'student'),
                                href: routes.instructor.course(course.id),
                            }))}
                            empty="No courses yet. Courses group your classes and contain the curriculum."
                        />
                        <Pagination paginator={courses} ariaLabel="Courses pagination" />
                    </SectionCard>
                </div>

                <aside className="flex min-w-0 flex-col gap-6" aria-label="Activity and shortcuts">
                    <SectionCard
                        title="Recent activity"
                        subtitle="Joins and calls are recorded automatically."
                        headerClassName="pb-3"
                    >
                        {activity.length === 0 ? (
                            <p className="border-t border-line px-5 py-4 text-[13px] leading-relaxed text-ink-muted">
                                There is no activity yet. New students and new calls appear here as they happen.
                            </p>
                        ) : (
                            <div className="border-t border-line">
                                <ActivityFeed items={activity} />
                            </div>
                        )}
                    </SectionCard>

                    <SectionCard title="Needs attention" headerClassName="pb-3">
                        {attention.length === 0 ? (
                            <p className="border-t border-line px-5 py-4 text-[13px] leading-relaxed text-ink-muted">
                                All caught up. New submissions, upcoming sessions and live rooms appear here.
                            </p>
                        ) : (
                            <ul className="divide-y divide-line border-t border-line">
                                {attention.map(({ label, href, icon: Icon }) => (
                                    <li key={label}>
                                        <Link
                                            href={href}
                                            className="group flex items-center gap-3 px-5 py-3 text-[13px] text-ink-muted transition-colors hover:bg-surface-sunken/40 hover:text-ink"
                                        >
                                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted">
                                                <Icon size={15} weight="duotone" aria-hidden="true" />
                                            </span>
                                            <span className="min-w-0 flex-1 truncate">{label}</span>
                                            <ArrowRight
                                                size={13}
                                                weight="bold"
                                                className="shrink-0 text-ink-soft transition-transform group-hover:translate-x-0.5"
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <div className="rounded-2xl bg-surface-sunken p-5">
                        <p className="text-[13.5px] font-semibold text-ink">How a class runs</p>
                        <ol className="mt-2 flex list-decimal flex-col gap-1.5 pl-4 text-[12px] leading-relaxed text-ink-muted">
                            <li>Create a class and read out its key.</li>
                            <li>Students type the key once and see the room here.</li>
                            <li>Start the live class when the lesson starts. Attendance follows the call.</li>
                        </ol>
                    </div>
                </aside>
            </div>

            <NewClassModal open={creating} courses={course_options} onClose={() => setCreating(false)} />
        </>
    );
}
