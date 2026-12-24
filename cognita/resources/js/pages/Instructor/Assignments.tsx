import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, ClipboardText, Plus } from '@phosphor-icons/react';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import FilterBar from '@/components/ui/FilterBar';
import FilterIndicators from '@/components/ui/FilterIndicators';
import ListToolbar from '@/components/ui/ListToolbar';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import Select from '@/components/ui/Select';
import CreateAssignmentModal from '@/components/instructor/CreateAssignmentModal';
import { useEffect, useRef, useState } from 'react';
import { cn, formatMoment, pluralize } from '@/lib/utils';
import { routes } from '@/lib/routes';
import type { InstructorAssignmentView, Paginated } from '@/types';

/**
 * Props for the instructor assignments page.
 *
 * @property assignments - Assignments created by the instructor.
 * @property classrooms - Classes the instructor can set work for.
 * @property courses - Courses the instructor can set work for.
 * @property filters - The current search text, class, course, and due date filters.
 */
interface AssignmentsProps {
    assignments: Paginated<InstructorAssignmentView>;
    classrooms: Array<{ id: number; name: string; course_id: number | null; course: string | null }>;
    courses: Array<{ id: number; title: string }>;
    filters: { q: string; classroom_id: number | null; course_id: number | null; due: string };
}

const DUE_OPTIONS = [
    { value: '', label: 'All dates' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'upcoming', label: 'Upcoming' },
    { value: 'none', label: 'No due date' },
];

/**
 * The instructor assignments page.
 *
 * This page lists assignments and provides search and filters by class,
 * course, and due date. The instructor can open an assignment to review
 * submissions or create a new assignment.
 *
 * @param props.assignments - Assignments created by the instructor.
 * @param props.classrooms - Classes the instructor can set work for.
 * @param props.courses - Courses the instructor can set work for.
 * @param props.filters - The current search and filter values.
 * @returns The assignments list page.
 */
export default function InstructorAssignments({ assignments, classrooms, courses, filters }: AssignmentsProps) {
    const [q, setQ] = useState(filters.q);
    const [classroomId, setClassroomId] = useState(filters.classroom_id === null ? '' : String(filters.classroom_id));
    const [courseId, setCourseId] = useState(filters.course_id === null ? '' : String(filters.course_id));
    const [due, setDue] = useState(filters.due);
    const firstSearch = useRef(true);

    function navigate(overrides: { q?: string; classroomId?: string; courseId?: string; due?: string } = {}): void {
        const next = {
            q: (overrides.q ?? q).trim(),
            classroom: overrides.classroomId ?? classroomId,
            course: overrides.courseId ?? courseId,
            due: overrides.due ?? due,
        };

        router.get(
            routes.instructor.assignments,
            {
                q: next.q === '' ? undefined : next.q,
                classroom_id: next.classroom === '' ? undefined : next.classroom,
                course_id: next.course === '' ? undefined : next.course,
                due: next.due === '' ? undefined : next.due,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => navigate({ q }), 400);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    function resetFilters(): void {
        setQ('');
        setClassroomId('');
        setCourseId('');
        setDue('');
        router.get(routes.instructor.assignments, {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    const filtering = filters.q !== '' || filters.classroom_id !== null || filters.course_id !== null || filters.due !== '';
    const activeCount =
        (filters.classroom_id !== null ? 1 : 0) + (filters.course_id !== null ? 1 : 0) + (filters.due !== '' ? 1 : 0);
    const selectedClassroom = classrooms.find((classroom) => classroom.id === filters.classroom_id) ?? null;
    const selectedCourse = courses.find((course) => course.id === filters.course_id) ?? null;
    const selectedDue = DUE_OPTIONS.find((option) => option.value === filters.due && option.value !== '') ?? null;
    const activeIndicators = [
        ...(selectedClassroom === null
            ? []
            : [
                  {
                      id: 'classroom',
                      label: 'Class',
                      value: selectedClassroom.course
                          ? `${selectedClassroom.name} · ${selectedClassroom.course}`
                          : selectedClassroom.name,
                      onRemove: () => {
                          setClassroomId('');
                          navigate({ classroomId: '' });
                      },
                  },
              ]),
        ...(selectedCourse === null
            ? []
            : [
                  {
                      id: 'course',
                      label: 'Course',
                      value: selectedCourse.title,
                      onRemove: () => {
                          setCourseId('');
                          navigate({ courseId: '' });
                      },
                  },
              ]),
        ...(selectedDue === null
            ? []
            : [
                  {
                      id: 'due',
                      label: 'Due',
                      value: selectedDue.label,
                      onRemove: () => {
                          setDue('');
                          navigate({ due: '' });
                      },
                  },
              ]),
    ];
    const [creating, setCreating] = useState(false);

    return (
        <>
            <Head title="Assignments" />

            <PageHeader
                eyebrow="Teaching"
                title="Assignments"
                description="Set work for a class, or for a whole course when it does not belong to one class. Review what students hand in, and record grades and feedback."
                actions={
                    <Button variant="primary" onClick={() => setCreating(true)}>
                        <Plus size={16} weight="bold" aria-hidden="true" />
                        New assignment
                    </Button>
                }
            />

            <div>
                <section className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2.5">
                        <h2 className="section-title">Your assignments</h2>
                        <p className="meta" role="status" aria-live="polite">
                            {pluralize(assignments.total, 'assignment')}
                        </p>
                    </div>

                    <ListToolbar
                        value={q}
                        onChange={setQ}
                        placeholder="Search assignments…"
                        ariaLabel="Search assignments"
                        filters={
                            <FilterBar activeCount={activeCount} onReset={resetFilters} align="end">
                                <label className="block">
                                    <span className="label">Class</span>
                                    <Select
                                        value={classroomId}
                                        ariaLabel="Filter by class"
                                        onChange={(value) => {
                                            setClassroomId(value);
                                            navigate({ classroomId: value });
                                        }}
                                        options={[
                                            { value: '', label: 'All classes' },
                                            ...classrooms.map((classroom) => ({
                                                value: String(classroom.id),
                                                label: classroom.course ? `${classroom.name} · ${classroom.course}` : classroom.name,
                                            })),
                                        ]}
                                    />
                                </label>
                                <label className="block">
                                    <span className="label">Course</span>
                                    <Select
                                        value={courseId}
                                        ariaLabel="Filter by course"
                                        onChange={(value) => {
                                            setCourseId(value);
                                            navigate({ courseId: value });
                                        }}
                                        options={[
                                            { value: '', label: 'All courses' },
                                            ...courses.map((course) => ({ value: String(course.id), label: course.title })),
                                        ]}
                                    />
                                </label>
                                <label className="block">
                                    <span className="label">Due date</span>
                                    <Select
                                        value={due}
                                        ariaLabel="Filter by due date"
                                        onChange={(value) => {
                                            setDue(value);
                                            navigate({ due: value });
                                        }}
                                        options={DUE_OPTIONS}
                                    />
                                </label>
                            </FilterBar>
                        }
                    />

                    <FilterIndicators indicators={activeIndicators} onClearAll={resetFilters} />

                    {assignments.total === 0 ? (
                        <div className="card">
                            {filtering ? (
                                <EmptyState
                                    title="No assignments match"
                                    body="Try another search or filter, or clear them all."
                                    action={
                                        <Button variant="outline" onClick={resetFilters}>
                                            Clear filters
                                        </Button>
                                    }
                                />
                            ) : (
                                <EmptyState title="No assignments yet" body="Create the first piece of work for a class or a course." />
                            )}
                        </div>
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {assignments.data.map((assignment) => {
                                const audience = assignment.audience ?? assignment.classroom ?? assignment.course ?? 'Course';

                                return (
                                    <li key={assignment.id} className="card">
                                        <Link href={routes.instructor.assignment(assignment.id)} className="flex flex-wrap items-center gap-4 p-4">
                                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted">
                                                <ClipboardText size={17} aria-hidden="true" />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <p className="text-[13.5px] font-semibold">{assignment.title}</p>
                                                <p className="meta mt-0.5">
                                                    {audience}
                                                    {!assignment.classroom && assignment.course ? ' · course-wide' : ''}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 flex-col items-end gap-1.5">
                                                <span className="chip chip-brand">
                                                    {assignment.graded_count}/{assignment.submissions_count} graded
                                                </span>
                                                <span className={cn('meta', assignment.overdue && 'text-danger')}>
                                                    {assignment.due_at ? `Due ${formatMoment(assignment.due_at)}` : 'No due date'}
                                                </span>
                                                <span className="flex items-center gap-1 text-[11.5px] font-medium text-brand">
                                                    Review <ArrowRight size={13} aria-hidden="true" />
                                                </span>
                                            </div>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <Pagination paginator={assignments} />
                </section>

            </div>

            <CreateAssignmentModal
                open={creating}
                classrooms={classrooms}
                courses={courses}
                onClose={() => setCreating(false)}
            />
        </>
    );
}
