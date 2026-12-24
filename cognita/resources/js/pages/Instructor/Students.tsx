import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Users,
} from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import Avatar from '@/components/ui/Avatar';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import FilterBar from '@/components/ui/FilterBar';
import FilterIndicators from '@/components/ui/FilterIndicators';
import ListToolbar from '@/components/ui/ListToolbar';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import Select from '@/components/ui/Select';
import Stat from '@/components/ui/Stat';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { Paginated } from '@/types';

/**
 * One student shown in the instructor students table.
 *
 * @property id - The student ID.
 * @property name - The student's name.
 * @property email - The student's email address.
 * @property initials - The student's initials.
 * @property classes - Classes the student is enrolled in.
 * @property sessions - The number of sessions joined in the last 30 days.
 * @property days - The number of days attended in the last 30 days.
 * @property time_in_class - Total time in class in the last 30 days, formatted for display.
 * @property last_seen - The date the student was last in a call.
 * @property present - Whether the student is currently in a call.
 * @property attended_today - Whether the student has attended a call today.
 */
interface StudentRow {
    id: number;
    name: string;
    email: string;
    initials: string;
    classes: Array<{ id: number; name: string }>;
    sessions: number;
    days: number;
    time_in_class: string;
    last_seen: string;
    present: boolean;
    attended_today: boolean;
}

/**
 * Props for the instructor students page.
 *
 * @property filters - The current search text and class filter.
 * @property stats - Totals for students, enrollments, students in call, and students active this week.
 * @property classrooms - Classes the instructor can filter by.
 * @property students - Students shown in the table.
 */
interface StudentsPageProps {
    filters: { q: string; classroom: number | null };
    stats: { students: number; seats: number; in_call: number; active_week: number };
    classrooms: Array<{ id: number; name: string; members: number }>;
    students: Paginated<StudentRow>;
}

/**
 * The attendance status chip for one student.
 *
 * @param props - Attendance state for the student.
 * @param props.present - Whether the student is currently in a call.
 * @param props.attendedToday - Whether the student has attended today.
 * @returns The status chip element.
 */
function StudentStatusChip({ present, attendedToday }: { present: boolean; attendedToday: boolean }) {
    return (
        <span
            className={cn(
                'chip',
                present ? 'chip-live' : attendedToday ? 'chip-brand' : 'chip-neutral',
            )}
        >
            {present ? (
                <>
                    <span className="live-dot" aria-hidden="true" />
                    In call
                </>
            ) : attendedToday ? (
                'Attended today'
            ) : (
                'Not yet'
            )}
        </span>
    );
}

/**
 * The instructor students page.
 *
 * This page lists students enrolled in the instructor's classes, with
 * sessions joined and time in class over the last 30 days. The
 * instructor can search by name or email or filter by class.
 *
 * @param props.filters - The current search text and class filter.
 * @param props.stats - Totals for students and activity.
 * @param props.classrooms - Classes the instructor can filter by.
 * @param props.students - Students shown in the table.
 * @returns The students list page.
 */
export default function InstructorStudents({ filters, stats, classrooms, students }: StudentsPageProps) {
    const [q, setQ] = useState(filters.q);
    const [classroom, setClassroom] = useState(filters.classroom === null ? '' : String(filters.classroom));
    const selected = classrooms.find((option) => String(option.id) === classroom) ?? null;
    const firstSearch = useRef(true);

    function navigate(overrides: { q?: string; classroom?: string } = {}): void {
        const nextQ = overrides.q ?? q;
        const nextClassroom = overrides.classroom ?? classroom;

        router.get(
            routes.instructor.students,
            {
                q: nextQ.trim() === '' ? undefined : nextQ.trim(),
                classroom: nextClassroom === '' ? undefined : nextClassroom,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => navigate({ q }), 350);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    function reset(): void {
        setQ('');
        setClassroom('');
        router.get(routes.instructor.students, {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    const filtering = filters.q !== '' || filters.classroom !== null;
    const activeCount = filters.classroom === null ? 0 : 1;
    const activeIndicators =
        selected === null
            ? []
            : [
                  {
                      id: 'classroom',
                      label: 'Class',
                      value: selected.name,
                      onRemove: reset,
                  },
              ];

    return (
        <>
            <Head title="Students" />

            <PageHeader
                eyebrow="Teaching"
                title="Students"
                description="This list shows everyone enrolled in your classes, with the calls they joined in the last month. Search by name or email, or filter the list to one class."
            />

            <section aria-label="Key metrics">
                <div className="kpi-row grid-cols-2 xl:grid-cols-4">
                    <Stat label="Students" value={stats.students} hint="Enrolled across your classes" />
                    <Stat label="Enrollments" value={stats.seats} hint="Class seats filled, all time" />
                    <Stat
                        label="In call now"
                        value={stats.in_call}
                        tone={stats.in_call > 0 ? 'live' : 'neutral'}
                        hint={stats.in_call > 0 ? 'Present in a live room' : 'No room is open right now'}
                    />
                    <Stat label="Active this week" value={stats.active_week} hint="Attended a call in the last 7 days" />
                </div>
            </section>

            <ListToolbar
                value={q}
                onChange={setQ}
                placeholder="Search name or email…"
                ariaLabel="Search students"
                filters={
                    <FilterBar activeCount={activeCount} onReset={reset} align="end">
                        <label className="block">
                            <span className="label">Class</span>
                            <Select
                                value={classroom}
                                ariaLabel="Filter by class"
                                onChange={(next) => {
                                    setClassroom(next);
                                    navigate({ classroom: next });
                                }}
                                options={[
                                    { value: '', label: 'All classes' },
                                    ...classrooms.map((option) => ({ value: String(option.id), label: option.name })),
                                ]}
                            />
                        </label>
                    </FilterBar>
                }
            />

            <FilterIndicators indicators={activeIndicators} onClearAll={reset} />

            <section className="card" aria-labelledby="students-heading">
                <div className="card-head">
                    <div>
                        <h2 id="students-heading" className="section-title">
                            {selected === null ? 'All students' : selected.name}
                        </h2>
                        <p className="meta mt-0.5" role="status" aria-live="polite">
                            {pluralize(students.total, 'student')}
                            {selected === null ? ' across your classes' : ` in ${selected.name}`}.
                        </p>
                    </div>
                    <span className="chip chip-neutral">
                        <Users size={13} aria-hidden="true" />
                        {filtering ? 'Filtered' : 'Everyone'}
                    </span>
                </div>

                {students.total === 0 ? (
                    <EmptyState
                        title={filtering ? 'No students match' : 'No students yet'}
                        body={
                            filtering
                                ? 'Try another search, or clear the class filter.'
                                : 'Students appear here as soon as they join one of your classes with its key.'
                        }
                        action={
                            filtering ? (
                                <Button variant="outline" onClick={reset}>
                                    Clear filters
                                </Button>
                            ) : (
                                <Link href={routes.instructor.classrooms} className="btn btn-outline">
                                    Share a class key
                                </Link>
                            )
                        }
                    />
                ) : (
                    <>
                    <div className="table-wrap hidden sm:block">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th className="th">Student</th>
                                    <th className="th">Classes</th>
                                    <th className="th text-right">Sessions</th>
                                    <th className="th text-right">In class</th>
                                    <th className="th">Last seen</th>
                                    <th className="th">Today</th>
                                </tr>
                            </thead>
                            <tbody>
                                {students.data.map((student) => (
                                    <tr key={student.id} className="row-hover">
                                        <td className="td">
                                            <div className="flex items-center gap-2.5">
                                                <Avatar name={student.name} size="sm" tone="neutral" />
                                                <div className="min-w-0">
                                                    <span className="block truncate font-medium text-ink">
                                                        {student.name}
                                                    </span>
                                                    <span className="block truncate text-xs text-ink-soft">
                                                        {student.email}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="td">
                                            <div className="flex max-w-[260px] flex-wrap gap-1.5">
                                                {student.classes.map((classroom) => (
                                                    <Link
                                                        key={classroom.id}
                                                        href={routes.instructor.classroom(classroom.id)}
                                                        className="chip bg-surface-sunken text-ink-muted transition hover:bg-brand-soft hover:text-brand"
                                                    >
                                                        {classroom.name}
                                                    </Link>
                                                ))}
                                            </div>
                                        </td>
                                        <td className="td text-right tabular">{student.sessions}</td>
                                        <td className="td text-right tabular">{student.time_in_class}</td>
                                        <td className="td whitespace-nowrap">{student.last_seen}</td>
                                        <td className="td">
                                            <StudentStatusChip present={student.present} attendedToday={student.attended_today} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {/* Phone layout: cards instead of a horizontally scrolling table. */}
                    <ul className="divide-y divide-line sm:hidden">
                        {students.data.map((student) => (
                            <li key={student.id} className="px-4 py-3.5">
                                <div className="flex items-start gap-2.5">
                                    <Avatar name={student.name} size="sm" tone="neutral" />
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-[13.5px] font-medium text-ink">{student.name}</p>
                                        <p className="truncate text-xs text-ink-soft">{student.email}</p>
                                    </div>
                                    <StudentStatusChip present={student.present} attendedToday={student.attended_today} />
                                </div>

                                {student.classes.length > 0 ? (
                                    <div className="mt-2.5 flex flex-wrap gap-1.5">
                                        {student.classes.map((classroom) => (
                                            <Link
                                                key={classroom.id}
                                                href={routes.instructor.classroom(classroom.id)}
                                                className="chip min-h-7 bg-surface-sunken text-ink-muted transition hover:bg-brand-soft hover:text-brand"
                                            >
                                                {classroom.name}
                                            </Link>
                                        ))}
                                    </div>
                                ) : null}

                                <dl className="mt-2.5 grid grid-cols-3 gap-2 text-[12px]">
                                    <div>
                                        <dt className="text-ink-soft">Sessions</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{student.sessions}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">In class</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{student.time_in_class}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">Last seen</dt>
                                        <dd className="mt-0.5 font-medium text-ink">{student.last_seen}</dd>
                                    </div>
                                </dl>
                            </li>
                        ))}
                    </ul>
                    </>
                )}

                <Pagination paginator={students} />
            </section>

            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-muted">
                <span>Sessions and time cover the last 30 days. “In call” uses the same connection check as the register.</span>
                <Link href={routes.instructor.attendance} className="btn btn-quiet btn-sm">
                    Attendance overview
                    <ArrowRight size={13} weight="bold" aria-hidden="true" />
                </Link>
            </div>
        </>
    );
}
