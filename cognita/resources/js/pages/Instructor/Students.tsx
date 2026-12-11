import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Users,
} from '@phosphor-icons/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Avatar from '@/components/ui/Avatar';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import FilterBar from '@/components/ui/FilterBar';
import SearchInput from '@/components/ui/SearchInput';
import Select from '@/components/ui/Select';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';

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
    students: StudentRow[];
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
    const selected = classrooms.find((classroom) => classroom.id === filters.classroom) ?? null;

    function navigate(overrides: { q?: string; classroom?: string } = {}): void {
        const nextQ = overrides.q ?? q;
        const nextClassroom = overrides.classroom ?? (filters.classroom === null ? '' : String(filters.classroom));

        router.get(
            routes.instructor.students,
            {
                q: nextQ.trim() === '' ? undefined : nextQ.trim(),
                classroom: nextClassroom === '' ? undefined : nextClassroom,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        navigate();
    }

    function reset(): void {
        setQ('');
        router.get(routes.instructor.students, {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    const filtering = filters.q !== '' || filters.classroom !== null;

    return (
        <>
            <Head title="Students" />

            <header>
                <h1 className="page-title">Students</h1>
                <p className="page-sub">
                    This list shows everyone enrolled in your classes, with the calls they joined in the last month.
                    Search by name or email, or filter the list to one class.
                </p>
            </header>

            <form onSubmit={submit} role="search">
                <div className="flex items-center gap-2.5">
                    <FilterBar active={filters.classroom !== null}>
                        <label className="w-[260px]">
                            <span className="label">Class</span>
                            <Select
                                value={filters.classroom === null ? '' : String(filters.classroom)}
                                onChange={(next) => navigate({ classroom: next })}
                                options={[
                                    { value: '', label: 'All classes' },
                                    ...classrooms.map((classroom) => ({ value: String(classroom.id), label: classroom.name })),
                                ]}
                            />
                        </label>

                        {filters.classroom !== null ? (
                            <Button type="button" variant="quiet" onClick={reset}>
                                Reset
                            </Button>
                        ) : null}
                    </FilterBar>

                    <SearchInput
                        className="flex-1"
                        label="Search"
                        value={q}
                        onChange={setQ}
                        placeholder="Name or email"
                        ariaLabel="Search students"
                    />

                    <Button type="submit" variant="primary" className="h-9 shrink-0">
                        Search
                    </Button>
                </div>
            </form>

            <section className="card" aria-labelledby="students-heading">
                <div className="card-head">
                    <div>
                        <h2 id="students-heading" className="section-title">
                            {selected === null ? 'All students' : selected.name}
                        </h2>
                        <p className="meta mt-0.5">
                            {pluralize(students.length, 'student')}
                            {selected === null ? ' across your classes' : ` in ${selected.name}`}.
                        </p>
                    </div>
                    <span className="chip chip-neutral">
                        <Users size={13} aria-hidden="true" />
                        {filtering ? 'Filtered' : 'Everyone'}
                    </span>
                </div>

                {students.length === 0 ? (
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
                    <div className="table-wrap">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th className="th">Student</th>
                                    <th className="th">Classes</th>
                                    <th className="th">Sessions</th>
                                    <th className="th">In class</th>
                                    <th className="th">Last seen</th>
                                    <th className="th">Today</th>
                                </tr>
                            </thead>
                            <tbody>
                                {students.map((student) => (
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
                                        <td className="td tabular">{student.sessions}</td>
                                        <td className="td tabular">{student.time_in_class}</td>
                                        <td className="td whitespace-nowrap">{student.last_seen}</td>
                                        <td className="td">
                                            <span
                                                className={cn(
                                                    'chip',
                                                    student.present
                                                        ? 'chip-live'
                                                        : student.attended_today
                                                          ? 'chip-brand'
                                                          : 'chip-neutral',
                                                )}
                                            >
                                                {student.present ? (
                                                    <>
                                                        <span className="live-dot" aria-hidden="true" />
                                                        In call
                                                    </>
                                                ) : student.attended_today ? (
                                                    'Attended today'
                                                ) : (
                                                    'Not yet'
                                                )}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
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
