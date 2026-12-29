import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarCheck,
    Microphone,
    Plus,
} from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import NewClassModal from '@/components/instructor/NewClassModal';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import KeyChip from '@/components/ui/KeyChip';
import FilterBar from '@/components/ui/FilterBar';
import FilterIndicators from '@/components/ui/FilterIndicators';
import ListToolbar from '@/components/ui/ListToolbar';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import Select from '@/components/ui/Select';
import LiveChip from '@/components/ui/LiveChip';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { Paginated } from '@/types';

/**
 * A class shown in the instructor classes table.
 *
 * @property id - The class ID.
 * @property name - The class name.
 * @property join_code - The class key students use to join.
 * @property course - The course name, or null if the class has no course.
 * @property members - The number of enrolled students.
 * @property materials - The number of files attached to the class.
 * @property live - Whether a call is currently open for the class.
 * @property in_call - The number of students currently in the call.
 * @property last_session - The date of the last session.
 * @property call_url - The URL of the class call.
 * @property class_url - The URL of the class page.
 * @property attendance_url - The URL of the class attendance page.
 */
interface TeachingClassCard {
    id: number;
    name: string;
    join_code: string;
    course: string | null;
    members: number;
    materials: number;
    live: boolean;
    in_call: number;
    last_session: string;
    call_url: string;
    class_url: string;
    attendance_url: string;
}

/**
 * Props for the instructor classes page.
 *
 * @property filters - The current search text, course, and status filters.
 * @property stats - Totals for classes, students, live classes, and classes with no course.
 * @property courses - Courses the instructor can filter by.
 * @property classrooms - Classes shown in the table.
 */
interface ClassroomsPageProps {
    filters: { q: string; course: number | null; status: 'all' | 'live' | 'idle' };
    stats: { classes: number; students: number; live: number; unassigned: number };
    courses: Array<{ id: number; title: string; classes: number }>;
    classrooms: Paginated<TeachingClassCard>;
}

/**
 * The instructor classes page.
 *
 * This page lists the instructor's classes with student counts, file
 * counts, and class keys. The instructor can search and filter the list,
 * open a class, join or start a call, or create a new class.
 *
 * @param props.filters - The current search text, course, and status filters.
 * @param props.stats - Totals shown above the table.
 * @param props.courses - Courses the instructor can filter by.
 * @param props.classrooms - Classes shown in the table.
 * @returns The classes list page.
 */
export default function InstructorClassrooms({ filters, stats, courses, classrooms }: ClassroomsPageProps) {
    const [creating, setCreating] = useState(false);
    const [q, setQ] = useState(filters.q);
    const [course, setCourse] = useState(filters.course === null ? '' : String(filters.course));
    const [status, setStatus] = useState(filters.status);

    function navigate(overrides: { q?: string; course?: string; status?: string } = {}): void {
        const nextQ = overrides.q ?? q;
        const nextCourse = overrides.course ?? course;
        const nextStatus = overrides.status ?? status;

        router.get(
            routes.instructor.classrooms,
            {
                q: nextQ.trim() === '' ? undefined : nextQ.trim(),
                course: nextCourse === '' ? undefined : nextCourse,
                status: nextStatus === 'all' ? undefined : nextStatus,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    // Text search uses a short delay before it navigates. The course and
    // status selects navigate immediately.
    const firstSearch = useRef(true);

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => navigate({ q }), 400);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    function reset(): void {
        setQ('');
        setCourse('');
        setStatus('all');
        router.get(routes.instructor.classrooms, {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    const filtering = filters.q !== '' || filters.course !== null || filters.status !== 'all';
    const activeCount = (filters.course !== null ? 1 : 0) + (filters.status !== 'all' ? 1 : 0);
    const selectedCourse = courses.find((option) => option.id === filters.course) ?? null;
    const activeIndicators = [
        ...(selectedCourse === null
            ? []
            : [
                  {
                      id: 'course',
                      label: 'Course',
                      value: selectedCourse.title,
                      onRemove: () => {
                          setCourse('');
                          navigate({ course: '' });
                      },
                  },
              ]),
        ...(filters.status === 'all'
            ? []
            : [
                  {
                      id: 'status',
                      label: 'Status',
                      value: filters.status === 'live' ? 'Live now' : 'Not live',
                      onRemove: () => {
                          setStatus('all');
                          navigate({ status: 'all' });
                      },
                  },
              ]),
    ];

    return (
        <>
            <Head title="Classes" />

            <PageHeader
                eyebrow="Teaching"
                title="Classes"
                description="This list shows every class you teach. Open a class to see its roster, key, board, and register. Create a new class when you need another group."
                actions={
                    <Button variant="primary" onClick={() => setCreating(true)}>
                        <Plus size={16} weight="bold" aria-hidden="true" />
                        New class
                    </Button>
                }
            />

            <ListToolbar
                value={q}
                onChange={setQ}
                placeholder="Search class name, course or key…"
                ariaLabel="Search classes"
                filters={
                    <FilterBar activeCount={activeCount} onReset={reset} align="end">
                        <label className="block">
                            <span className="label">Course</span>
                            <Select
                                value={course}
                                ariaLabel="Course"
                                onChange={(next) => {
                                    setCourse(next);
                                    navigate({ course: next });
                                }}
                                options={[
                                    { value: '', label: 'All courses' },
                                    ...courses.map((option) => ({ value: String(option.id), label: option.title })),
                                ]}
                            />
                        </label>

                        <label className="block">
                            <span className="label">Status</span>
                            <Select
                                value={status}
                                ariaLabel="Status"
                                onChange={(next) => {
                                    setStatus(next as 'all' | 'live' | 'idle');
                                    navigate({ status: next });
                                }}
                                options={[
                                    { value: 'all', label: 'All classes' },
                                    { value: 'live', label: 'Live now' },
                                    { value: 'idle', label: 'Not live' },
                                ]}
                            />
                        </label>
                    </FilterBar>
                }
            />

            <FilterIndicators indicators={activeIndicators} onClearAll={reset} />

            <section className="card" aria-labelledby="class-list-heading">
                <div className="card-head">
                    <div>
                        <h2 id="class-list-heading" className="section-title">
                            {filtering ? pluralize(classrooms.total, 'match') : 'All classes'}
                        </h2>
                        <p className="meta mt-0.5" role="status" aria-live="polite">
                            {filtering ? `${pluralize(classrooms.total, 'match')} · ` : ''}
                            {pluralize(stats.students, 'student')} · {pluralize(stats.classes, 'class')}
                        </p>
                    </div>
                    <span className={cn('chip', stats.live > 0 ? 'chip-live' : 'chip-neutral')}>
                        {pluralize(stats.live, 'live')}
                    </span>
                </div>

                {classrooms.total === 0 ? (
                    <EmptyState
                        title={filtering ? 'No classes match those filters' : 'No classes yet'}
                        body={
                            filtering
                                ? 'Try another search, course or status.'
                                : 'A class key is created when you create the class. Students type that key to join the room. A board is attached to the class automatically.'
                        }
                        action={
                            filtering ? (
                                <Button variant="outline" onClick={reset}>
                                    Clear filters
                                </Button>
                            ) : (
                                <Button variant="primary" onClick={() => setCreating(true)}>
                                    <Plus size={16} weight="bold" aria-hidden="true" />
                                    Create your first class
                                </Button>
                            )
                        }
                    />
                ) : (
                    <>
                    <div className="table-wrap hidden sm:block">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th className="th">Class</th>
                                    <th className="th text-right">Students</th>
                                    <th className="th text-right">In call</th>
                                    <th className="th text-right">Files</th>
                                    <th className="th">Last session</th>
                                    <th className="th">Key</th>
                                    <th className="th text-right">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {classrooms.data.map((classroom) => (
                                    <tr key={classroom.id} className={cn('row-hover', classroom.live && 'bg-live/5')}>
                                        <td className="td">
                                            <span className="flex items-center gap-2">
                                                <Link
                                                    href={routes.instructor.classroom(classroom.id)}
                                                    className="text-[13.5px] font-semibold tracking-[-0.01em] hover:text-brand"
                                                >
                                                    {classroom.name}
                                                </Link>
                                                {classroom.live ? <LiveChip label="Live" /> : null}
                                            </span>
                                            <span className="meta mt-0.5 block">
                                                {classroom.course ?? 'Standalone class'}
                                            </span>
                                        </td>
                                        <td className="td text-right font-medium tabular-nums">{classroom.members}</td>
                                        <td className="td text-right tabular-nums">
                                            {classroom.in_call > 0 ? classroom.in_call : '-'}
                                        </td>
                                        <td className="td text-right tabular-nums">{classroom.materials}</td>
                                        <td className="td whitespace-nowrap text-ink-muted">{classroom.last_session}</td>
                                        <td className="td">
                                            <KeyChip code={classroom.join_code} compact />
                                        </td>
                                        <td className="td">
                                            <div className="flex items-center justify-end whitespace-nowrap">
                                                <Link href={routes.call(classroom.id)} className="btn btn-primary btn-sm">
                                                    <Microphone size={15} weight="duotone" aria-hidden="true" />
                                                    {classroom.live ? 'Join live class' : 'Start live class'}
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <ul className="divide-y divide-line sm:hidden">
                        {classrooms.data.map((classroom) => (
                            <li key={classroom.id} className={cn('px-4 py-3.5', classroom.live && 'bg-live/5')}>
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Link
                                                href={routes.instructor.classroom(classroom.id)}
                                                className="truncate text-[13.5px] font-semibold tracking-[-0.01em] text-ink hover:text-brand"
                                            >
                                                {classroom.name}
                                            </Link>
                                            {classroom.live ? <LiveChip label="Live" /> : null}
                                        </div>
                                        <p className="meta mt-0.5 truncate">{classroom.course ?? 'Standalone class'}</p>
                                        <p className="meta mt-0.5 truncate">Last session {classroom.last_session}</p>
                                    </div>
                                    <KeyChip code={classroom.join_code} compact />
                                </div>

                                <dl className="mt-3 grid grid-cols-3 gap-2 border-t border-line/70 pt-3 text-[12px]">
                                    <div>
                                        <dt className="text-ink-soft">Students</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{classroom.members}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">In call</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{classroom.in_call > 0 ? classroom.in_call : '-'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">Files</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{classroom.materials}</dd>
                                    </div>
                                </dl>

                                <div className="mt-3 flex flex-wrap gap-2">
                                    <Link href={routes.instructor.classroom(classroom.id)} className="btn btn-outline btn-sm min-h-9 flex-1 justify-center">
                                        Open class
                                        <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                    </Link>
                                    <Link
                                        href={routes.call(classroom.id)}
                                        className="btn btn-primary btn-sm min-h-9 flex-1 justify-center"
                                    >
                                        <Microphone size={15} weight="duotone" aria-hidden="true" />
                                        {classroom.live ? 'Join live class' : 'Start live class'}
                                    </Link>
                                </div>
                            </li>
                        ))}
                    </ul>
                    <Pagination paginator={classrooms} />
                    </>
                )}
            </section>

            <NewClassModal open={creating} courses={courses} onClose={() => setCreating(false)} />
        </>
    );
}
