import { Head, Link, router, useForm } from '@inertiajs/react';
import type { InertiaForm } from '@inertiajs/react';
import { ArrowRight, Books, EyeSlash, LinkSimple, PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import CourseCover from '@/components/learning/CourseCover';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import ModalFooter from '@/components/ui/ModalFooter';
import EmptyState from '@/components/ui/EmptyState';
import { Field, TextArea, TextInput } from '@/components/ui/Field';
import Modal from '@/components/ui/Modal';
import SearchInput from '@/components/ui/SearchInput';
import Select from '@/components/ui/Select';
import { useToast } from '@/components/ui/Toast';
import { routes } from '@/lib/routes';
import { pluralize } from '@/lib/utils';
import type { CourseSummary } from '@/types';

interface CoursesProps {
    courses: CourseSummary[];
}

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

function courseData(course?: CourseSummary): CourseFormData {
    return {
        title: course?.title ?? '',
        description: course?.description ?? '',
        status: course?.status ?? 'published',
        is_private: course?.is_private ?? false,
    };
}

function coursePayload(data: CourseFormData): Record<string, unknown> {
    return {
        title: data.title,
        description: data.description,
        status: data.status,
        is_private: data.is_private,
    };
}

export default function InstructorCourses({ courses }: CoursesProps) {
    const form = useForm<CourseFormData>(courseData());
    const destroy = useForm({});
    const [editing, setEditing] = useState<CourseSummary | null>(null);
    const [confirming, setConfirming] = useState<number | null>(null);
    const [query, setQuery] = useState('');
    const toast = useToast();

    async function copyPrivateLink(course: CourseSummary): Promise<void> {
        const url = `${window.location.origin}${routes.student.course(course.id)}`;

        try {
            await navigator.clipboard.writeText(url);
            toast.push({
                title: 'Private link copied',
                description: 'Send it to your in-person students; it opens this course without listing it.',
                tone: 'success',
            });
        } catch {
            toast.push({ title: 'Copy this link', description: url, tone: 'info', duration: 0 });
        }
    }

    /**
     * The course endpoint takes the whole course, so the quick publish toggle
     * sends the course as it stands with only the status changed.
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

    /** The list is filtered in the browser: one teacher owns a handful of courses. */
    const visible = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (needle === '') {
            return courses;
        }

        return courses.filter((course) =>
            `${course.title} ${course.description ?? ''}`.toLowerCase().includes(needle),
        );
    }, [courses, query]);

    function create(event: FormEvent): void {
        event.preventDefault();
        form.transform(coursePayload);
        form.post(routes.instructor.courses, {
            preserveScroll: true,
            onSuccess: (page) => {
                const list = (page.props.courses ?? []) as CourseSummary[];
                const created = list.reduce((max, course) => Math.max(max, course.id), 0);

                if (created > 0) {
                    router.visit(routes.instructor.courseEdit(created));
                }
            },
        });
    }

    return (
        <>
            <Head title="Courses" />

            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="page-title">Courses</h1>
                    <p className="page-sub">
                        A course is a textbook: sections in order, lessons inside them. Create one, then open it
                        to write.
                    </p>
                </div>
                <Link href={routes.instructor.dashboard} className="btn btn-quiet">
                    Back to overview
                </Link>
            </header>

            <div className="grid items-start gap-5 lg:grid-cols-[360px_1fr] lg:gap-6">
                <form onSubmit={create} className="card order-2 p-4 lg:order-1 lg:sticky lg:top-20">
                    <div className="flex items-center gap-2">
                        <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand-soft text-brand">
                            <Plus size={16} weight="bold" aria-hidden="true" />
                        </span>
                        <h2 className="section-title">New course</h2>
                    </div>

                    <div className="mt-4 flex flex-col gap-4">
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
                            hint="Optional, two lines are plenty."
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

                        <Button type="submit" variant="primary" loading={form.processing} disabled={form.data.title.trim() === ''}>
                            {form.processing ? 'Creating' : 'Create course'}
                        </Button>
                    </div>
                </form>

                <section className="order-1 flex flex-col gap-4 lg:order-2" aria-labelledby="course-list-heading">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="course-list-heading" className="section-title">
                            All courses
                        </h2>
                        {courses.length > 0 ? (
                            <SearchInput
                                className="w-full sm:w-64"
                                value={query}
                                onChange={setQuery}
                                placeholder="Search courses"
                                ariaLabel="Search courses"
                            />
                        ) : null}
                    </div>

                    {courses.length === 0 ? (
                        <div className="card">
                            <EmptyState
                                title="No courses yet"
                                body="Create your first course, then open it to write its sections and lessons."
                            />
                        </div>
                    ) : visible.length === 0 ? (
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
                        <ul className="flex flex-col gap-3">
                            {visible.map((course) => (
                                <li key={course.id} className="card flex items-start gap-3 p-4">
                                    <span className="hidden h-14 w-20 shrink-0 overflow-hidden rounded-lg border border-line bg-surface-sunken sm:block">
                                        <CourseCover title={course.title} description={course.description} />
                                    </span>
                                    <div className="flex min-w-0 flex-1 flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="text-[15px] font-semibold">{course.title}</h3>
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
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1">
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
                                    </div>

                                    <p className="mt-2 max-w-[62ch] text-sm leading-relaxed text-ink-muted">
                                        {course.description ?? 'No description yet.'}
                                    </p>

                                    {confirming === course.id ? (
                                        <form
                                            onSubmit={(event) => {
                                                event.preventDefault();
                                                setConfirming(null);
                                            }}
                                            className="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-danger/20 bg-danger-soft/60 px-3 py-2.5"
                                        >
                                            <p className="text-sm text-ink">Delete this course? Its classes are kept.</p>
                                            <div className="ml-auto flex gap-2">
                                                <Button variant="quiet" size="sm" onClick={() => setConfirming(null)}>
                                                    Cancel
                                                </Button>
                                                <Button
                                                    variant="danger"
                                                    size="sm"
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
                </section>
            </div>

            <Modal open={editing !== null} title="Edit course" onClose={() => setEditing(null)}>
                {editing ? <EditCourseForm course={editing} onDone={() => setEditing(null)} /> : null}
            </Modal>
        </>
    );
}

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
