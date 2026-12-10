import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, ClipboardText, Plus } from '@phosphor-icons/react';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import SearchInput from '@/components/ui/SearchInput';
import DateTimePicker from '@/components/ui/DateTimePicker';
import { Field, TextArea, TextInput } from '@/components/ui/Field';
import Select from '@/components/ui/Select';
import { useEffect, useRef, useState } from 'react';
import { cn, formatMoment } from '@/lib/utils';
import { routes } from '@/lib/routes';
import type { InstructorAssignmentView } from '@/types';

interface AssignmentsProps {
    assignments: InstructorAssignmentView[];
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
    const form = useForm<{
        classroom_id: string;
        course_id: string;
        title: string;
        description: string;
        instructions: string;
        due_at: string;
        max_points: string;
        file: File | null;
    }>({
        classroom_id: '',
        course_id: '',
        title: '',
        description: '',
        instructions: '',
        due_at: '',
        max_points: '20',
        file: null,
    });

    function create(): void {
        form.post(routes.instructor.assignments, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('title', 'description', 'instructions', 'due_at', 'file'),
        });
    }

    function chooseClassroom(value: string): void {
        form.setData('classroom_id', value);

        const classroom = classrooms.find((row) => String(row.id) === value);

        if (classroom?.course_id != null) {
            form.setData('course_id', String(classroom.course_id));
        }
    }

    return (
        <>
            <Head title="Assignments" />

            <header>
                <p className="eyebrow">Teaching</p>
                <h1 className="page-title mt-1.5">Assignments</h1>
                <p className="page-sub max-w-[72ch]">
                    Set work for a class, or for a whole course when it does not belong to one class. Review what
                    students hand in, and record grades and feedback.
                </p>
            </header>

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                <section className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2.5">
                        <h2 className="section-title">Your assignments</h2>
                        <div className="ml-auto flex w-full flex-wrap items-center gap-2 sm:w-auto">
                            <SearchInput
                                className="min-w-[170px] flex-1 sm:flex-none sm:w-[190px]"
                                value={q}
                                onChange={setQ}
                                placeholder="Search assignments"
                                ariaLabel="Search assignments"
                            />
                            <div className="w-[160px]">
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
                            </div>
                            <div className="w-[150px]">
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
                            </div>
                            <div className="w-[130px]">
                                <Select
                                    value={due}
                                    ariaLabel="Filter by due date"
                                    onChange={(value) => {
                                        setDue(value);
                                        navigate({ due: value });
                                    }}
                                    options={DUE_OPTIONS}
                                />
                            </div>
                            {filtering ? (
                                <button
                                    type="button"
                                    onClick={resetFilters}
                                    className="text-[13px] font-medium text-ink-muted underline-offset-2 hover:text-ink hover:underline"
                                >
                                    Clear all
                                </button>
                            ) : null}
                        </div>
                    </div>

                    {assignments.length === 0 ? (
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
                            {assignments.map((assignment) => {
                                const audience = assignment.audience ?? assignment.classroom ?? assignment.course ?? 'Course';

                                return (
                                    <li key={assignment.id} className="card">
                                        <Link href={assignment.url} className="flex flex-wrap items-center gap-4 p-4">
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
                </section>

                <aside className="card p-4">
                    <div className="flex items-center gap-2">
                        <Plus size={16} className="text-brand" aria-hidden="true" />
                        <h2 className="section-title">New assignment</h2>
                    </div>

                    <form
                        onSubmit={(event) => { event.preventDefault(); create(); }}
                        className="mt-4 flex flex-col gap-3"
                    >
                        <Field label="Class (optional)" error={form.errors.classroom_id} hint="Leave empty for a course-wide assignment.">
                            {(id) => (
                                <Select
                                    id={id}
                                    value={form.data.classroom_id}
                                    onChange={chooseClassroom}
                                    placeholder="No class — course only"
                                    options={[
                                        { value: '', label: 'No class — course only' },
                                        ...classrooms.map((classroom) => ({
                                            value: String(classroom.id),
                                            label: classroom.course ? `${classroom.name} · ${classroom.course}` : classroom.name,
                                        })),
                                    ]}
                                />
                            )}
                        </Field>
                        <Field label="Course" error={form.errors.course_id} hint="Required when the assignment is not tied to a class.">
                            {(id) => (
                                <Select
                                    id={id}
                                    value={form.data.course_id}
                                    onChange={(value) => form.setData('course_id', value)}
                                    placeholder="Choose a course"
                                    invalid={Boolean(form.errors.course_id)}
                                    options={courses.map((course) => ({
                                        value: String(course.id),
                                        label: course.title,
                                    }))}
                                />
                            )}
                        </Field>
                        <Field label="Title" error={form.errors.title}>
                            {(id) => (
                                <TextInput id={id} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                            )}
                        </Field>
                        <Field label="Description" error={form.errors.description}>
                            {(id) => (
                                <TextArea id={id} rows={3} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                            )}
                        </Field>
                        <Field label="Instructions" error={form.errors.instructions}>
                            {(id) => (
                                <TextArea id={id} rows={4} value={form.data.instructions} onChange={(event) => form.setData('instructions', event.target.value)} />
                            )}
                        </Field>
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Due date" error={form.errors.due_at}>
                                {(id) => (
                                    <DateTimePicker id={id} mode="datetime" value={form.data.due_at} onChange={(value) => form.setData('due_at', value)} invalid={Boolean(form.errors.due_at)} ariaLabel="Due date and time" />
                                )}
                            </Field>
                            <Field label="Max points" error={form.errors.max_points}>
                                {(id) => (
                                    <TextInput id={id} type="number" min={1} max={1000} value={form.data.max_points} onChange={(event) => form.setData('max_points', event.target.value)} />
                                )}
                            </Field>
                        </div>
                        <Field label="Brief (optional)" error={form.errors.file} hint="Up to 10 MB. Students can download it with the assignment.">
                            {(id) => (
                                <input
                                    key={form.data.file ? 'picked' : 'empty'}
                                    id={id}
                                    type="file"
                                    className="input"
                                    onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)}
                                />
                            )}
                        </Field>
                        <Button type="submit" variant="primary" loading={form.processing} className="w-full justify-center">
                            {form.processing ? 'Creating' : 'Create assignment'}
                        </Button>
                    </form>
                </aside>
            </div>
        </>
    );
}
