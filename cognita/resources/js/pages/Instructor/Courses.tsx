import { Head, Link, router, useForm } from '@inertiajs/react';
import type { InertiaForm } from '@inertiajs/react';
import { ArrowRight, Books, EyeSlash, LinkSimple, PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import CourseCover from '@/components/learning/CourseCover';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import ModalFooter from '@/components/ui/ModalFooter';
import EmptyState from '@/components/ui/EmptyState';
import { Field, TextArea, TextInput } from '@/components/ui/Field';
import Modal from '@/components/ui/Modal';
import ListToolbar from '@/components/ui/ListToolbar';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import Select from '@/components/ui/Select';
import { notify } from '@/lib/alerts';
import { routes } from '@/lib/routes';
import { pluralize } from '@/lib/utils';
import type { CourseSummary, Paginated } from '@/types';

/**
 * Props for the instructor courses page.
 *
 * @property courses - Courses created by the instructor.
 */
interface CoursesProps {
    courses: Paginated<CourseSummary>;
    filters: { q: string };
    created_course_id: number | null;
}

/**
 * Data held by the create and edit course forms.
 *
 * @property title - The course title.
 * @property description - The course description.
 * @property status - The course status value.
 * @property is_private - Whether the course is private and unlisted.
 */
interface CourseFormData {
    title: string;
    description: string;
    status: string;
    is_private: boolean;
}

const COURSE_STATUSES = [
    { value: 'draft', label: 'Draft' },
    { value: 'published', label: 'Published' },
    { value: 'archived', label: 'Archived' },
];

/**
 * Returns form data for a new course, or for an existing course when one is given.
 *
 * @param course - The existing course, or undefined for a new course.
 * @returns The form data.
 */
function courseData(course?: CourseSummary): CourseFormData {
    return {
        title: course?.title ?? '',
        description: course?.description ?? '',
        status: course?.status ?? 'published',
        is_private: course?.is_private ?? false,
    };
}

/**
 * Returns the request payload for the create and update course endpoints.
 *
 * @param data - The form data to send.
 * @returns The request payload.
 */
function coursePayload(data: CourseFormData): Record<string, unknown> {
    return {
        title: data.title,
        description: data.description,
        status: data.status,
        is_private: data.is_private,
    };
}

/**
 * The instructor courses page.
 *
 * This page lists the instructor's courses. The instructor can search
 * the list, create a course, open a course to write it, publish or
 * unpublish a course, edit course details, delete a course, or copy the
 * link for a private course.
 *
 * @param props.courses - Courses created by the instructor.
 * @returns The courses list page.
 */
export default function InstructorCourses({ courses, filters, created_course_id }: CoursesProps) {
    const form = useForm<CourseFormData>(courseData());
    const destroy = useForm({});
    const [editing, setEditing] = useState<CourseSummary | null>(null);
    const [confirming, setConfirming] = useState<number | null>(null);
    const [query, setQuery] = useState(filters.q);
    const firstSearch = useRef(true);

    /**
     * Copies the direct link for a private course to the clipboard.
     *
     * @param course - The private course to copy the link for.
     * @returns A promise that resolves when the copy attempt finishes.
     */
    async function copyPrivateLink(course: CourseSummary): Promise<void> {
        const url = `${window.location.origin}${routes.student.course(course.id)}`;

        try {
            await navigator.clipboard.writeText(url);
            notify({
                title: 'Private link copied',
                text: 'Send this link to students who are present with you. It opens this course without listing it in the catalogue.',
                tone: 'success',
            });
        } catch {
            notify({ title: 'Copy this link', text: url, tone: 'info', duration: 0 });
        }
    }

    /**
     * Publishes or unpublishes a course.
     *
     * The course endpoint requires the whole course. This function sends
     * the current course data with only the status changed.
     *
     * @param course - The course to publish or unpublish.
     */
    function toggleStatus(course: CourseSummary): void {
        router.patch(
            routes.instructor.course(course.id),
            {
                title: course.title,
                description: course.description,
                status: course.status === 'published' ? 'draft' : 'published',
                is_private: course.is_private,
            },
            { preserveScroll: true },
        );
    }

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => {
            const term = query.trim();

            router.get(routes.instructor.courses, term === '' ? {} : { q: term }, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 350);

        return () => clearTimeout(timer);
    }, [query]);

    const filtering = filters.q !== '';
    const rows = courses.data;

    function create(event: FormEvent): void {
        event.preventDefault();
        form.transform(coursePayload);
        form.post(routes.instructor.courses, {
            preserveScroll: true,
            onSuccess: (page) => {
                const props = page.props as { created_course_id?: number | null };
                const created = Number(props.created_course_id ?? created_course_id ?? 0);

                if (created > 0) {
                    router.visit(routes.instructor.courseEdit(created));
                }
            },
        });
    }

    const [creating, setCreating] = useState(false);

    return (
        <>
            <Head title="Courses" />

            <PageHeader
                eyebrow="Teaching"
                title="Courses"
                description="A course contains sections in order, with lessons inside them. Create a course, then open it to write."
                actions={
                    <Button variant="primary" onClick={() => setCreating(true)}>
                        <Plus size={16} weight="bold" aria-hidden="true" />
                        New course
                    </Button>
                }
            />

            {courses.total > 0 || filtering ? (
                <ListToolbar
                    value={query}
                    onChange={setQuery}
                    placeholder="Search courses…"
                    ariaLabel="Search courses"
                />
            ) : null}

            <section className="flex flex-col gap-4" aria-labelledby="course-list-heading">
                <div className="flex flex-wrap items-center gap-3">
                    <h2 id="course-list-heading" className="section-title">
                        {filtering ? pluralize(courses.total, 'match') : 'All courses'}
                    </h2>
                    <p className="meta" role="status" aria-live="polite">
                        {filtering
                            ? `Showing ${courses.total} ${courses.total === 1 ? 'match' : 'matches'}`
                            : pluralize(courses.total, 'course')}
                    </p>
                </div>

                {courses.total === 0 && !filtering ? (
                    <div className="card">
                        <EmptyState
                            title="No courses yet"
                            body="Create your first course, then open it to write its sections and lessons."
                            action={
                                <Button variant="primary" onClick={() => setCreating(true)}>
                                    <Plus size={15} weight="bold" aria-hidden="true" />
                                    New course
                                </Button>
                            }
                        />
                    </div>
                ) : courses.total === 0 ? (
                    <div className="card">
                        <EmptyState
                            title="No courses match"
                            body="Try another word, or clear the search to see every course you teach."
                            action={
                                <Button variant="outline" onClick={() => setQuery('')}>
                                    Clear search
                                </Button>
                            }
                        />
                    </div>
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {rows.map((course) => (
                            <li key={course.id} className="card flex flex-col gap-3 p-4">
                                <div className="flex items-start gap-3">
                                    <span className="hidden h-14 w-20 shrink-0 overflow-hidden rounded-lg border border-line bg-surface-sunken sm:block">
                                        <CourseCover title={course.title} description={course.description} />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="text-[15px] font-semibold text-ink">{course.title}</h3>
                                            <span
                                                className={
                                                    course.status === 'published'
                                                        ? 'chip chip-brand'
                                                        : 'chip chip-neutral'
                                                }
                                            >
                                                {course.status_label ?? 'Published'}
                                            </span>
                                            {course.is_private ? (
                                                <span className="chip chip-neutral">
                                                    <EyeSlash size={12} aria-hidden="true" />
                                                    Private
                                                </span>
                                            ) : null}
                                        </div>
                                        <p className="meta mt-1">
                                            {pluralize(course.classrooms_count, 'class')}
                                            {course.created_at ? ` · created ${course.created_at}` : ''}
                                        </p>
                                        <p className="mt-2 text-sm leading-relaxed text-ink-muted">
                                            {course.description ?? 'No description yet.'}
                                        </p>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-1 border-t border-line pt-3">
                                    <Link href={routes.instructor.courseEdit(course.id)} className="btn btn-primary btn-sm">
                                        <Books size={15} aria-hidden="true" />
                                        Write
                                    </Link>
                                    {course.is_private ? (
                                        <button
                                            type="button"
                                            className="btn btn-quiet btn-sm"
                                            onClick={() => void copyPrivateLink(course)}
                                        >
                                            <LinkSimple size={15} aria-hidden="true" />
                                            Copy link
                                        </button>
                                    ) : null}
                                    <button
                                        type="button"
                                        className="btn btn-quiet btn-sm"
                                        onClick={() => toggleStatus(course)}
                                    >
                                        {course.status === 'published' ? 'Unpublish' : 'Publish'}
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-quiet btn-sm"
                                        onClick={() => setEditing(course)}
                                    >
                                        <PencilSimple size={15} aria-hidden="true" />
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-quiet btn-sm text-danger hover:bg-danger-soft"
                                        onClick={() => setConfirming(course.id)}
                                    >
                                        <Trash size={15} aria-hidden="true" />
                                        Delete
                                    </button>
                                </div>

                                {confirming === course.id ? (
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            setConfirming(null);
                                        }}
                                        className="flex flex-wrap items-center gap-2 rounded-xl border border-danger/20 bg-danger-soft/60 px-3 py-2.5"
                                    >
                                        <p className="text-sm text-ink">Delete this course? Its classes are kept.</p>
                                        <div className="ml-auto flex gap-2">
                                            <Button variant="quiet" size="sm" onClick={() => setConfirming(null)}>
                                                Cancel
                                            </Button>
                                            <Button
                                                variant="danger"
                                                size="sm"
                                                loading={destroy.processing}
                                                onClick={() =>
                                                    destroy.delete(routes.instructor.course(course.id), {
                                                        preserveScroll: true,
                                                        onFinish: () => setConfirming(null),
                                                    })
                                                }
                                            >
                                                Delete course
                                            </Button>
                                        </div>
                                    </form>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination paginator={courses} />
            </section>

            <Modal open={creating} title="New course" description="Name the course, then write it in the course editor." onClose={() => setCreating(false)}>
                <form onSubmit={create} className="flex flex-col gap-4">
                    <Field label="Title" error={form.errors.title}>
                        {(id) => (
                            <TextInput
                                id={id}
                                value={form.data.title}
                                onChange={(event) => form.setData('title', event.target.value)}
                                placeholder="Foundations of Applied Physics"
                                invalid={Boolean(form.errors.title)}
                            />
                        )}
                    </Field>

                    <Field
                        label="Description"
                        hint="Optional. One or two lines are enough."
                        error={form.errors.description}
                    >
                        {(id) => (
                            <TextArea
                                id={id}
                                value={form.data.description}
                                onChange={(event) => form.setData('description', event.target.value)}
                                placeholder="Mechanics, momentum and energy, taught live twice a week."
                                rows={3}
                                invalid={Boolean(form.errors.description)}
                            />
                        )}
                    </Field>

                    <Field label="Status" error={form.errors.status}>
                        {(id) => (
                            <Select
                                id={id}
                                value={form.data.status}
                                onChange={(status) => form.setData('status', status)}
                                options={COURSE_STATUSES}
                            />
                        )}
                    </Field>

                    <CourseVisibilityField form={form} />

                    <ModalFooter
                        onCancel={() => setCreating(false)}
                        submitLabel="Create course"
                        busyLabel="Creating"
                        busy={form.processing}
                    />
                </form>
            </Modal>

            <Modal open={editing !== null} title="Edit course" onClose={() => setEditing(null)}>
                {editing ? <EditCourseForm course={editing} onDone={() => setEditing(null)} /> : null}
            </Modal>
        </>
    );
}

/**
 * Shows the private course checkbox and its explanation.
 *
 * @param props.form - The course form.
 * @returns The visibility field.
 */
function CourseVisibilityField({ form }: { form: InertiaForm<CourseFormData> }) {
    return (
        <label className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-line bg-surface-sunken/50 p-3">
            <input
                type="checkbox"
                checked={form.data.is_private}
                onChange={(event) => form.setData('is_private', event.target.checked)}
                className="mt-0.5 h-4 w-4 rounded border-line-strong text-brand focus:ring-brand"
            />
            <span>
                <span className="block text-[13px] font-medium text-ink">Private course (unlisted)</span>
                <span className="mt-0.5 block text-[12px] leading-relaxed text-ink-muted">
                    It will not appear in the student catalogue. Students with the direct link, or who join one of its
                    classes with a key, can still open it.
                </span>
            </span>
        </label>
    );
}

/**
 * Shows the form for editing a course.
 *
 * @param props.course - The course being edited.
 * @param props.onDone - Called after the course is saved.
 * @returns The edit course form.
 */
function EditCourseForm({ course, onDone }: { course: CourseSummary; onDone: () => void }) {
    const form = useForm<CourseFormData>(courseData(course));

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.transform(coursePayload);
        form.patch(routes.instructor.course(course.id), {
            preserveScroll: true,
            onSuccess: onDone,
        });
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <Field label="Title" error={form.errors.title}>
                {(id) => (
                    <TextInput
                        id={id}
                        value={form.data.title}
                        onChange={(event) => form.setData('title', event.target.value)}
                        invalid={Boolean(form.errors.title)}
                    />
                )}
            </Field>

            <Field label="Description" error={form.errors.description}>
                {(id) => (
                    <TextArea
                        id={id}
                        value={form.data.description}
                        onChange={(event) => form.setData('description', event.target.value)}
                        rows={3}
                    />
                )}
            </Field>

            <Field label="Status" error={form.errors.status}>
                {(id) => (
                    <Select
                        id={id}
                        value={form.data.status}
                        onChange={(status) => form.setData('status', status)}
                        options={COURSE_STATUSES}
                    />
                )}
            </Field>

            <CourseVisibilityField form={form} />

            <ModalFooter
                onCancel={onDone}
                submitLabel="Save changes"
                busy={form.processing}
                icon={<ArrowRight size={15} weight="bold" aria-hidden="true" />}
            />
        </form>
    );
}
