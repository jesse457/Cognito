import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import DateTimePicker from '@/components/ui/DateTimePicker';
import { Field, TextArea, TextInput } from '@/components/ui/Field';
import FilePicker from '@/components/ui/FilePicker';
import Modal from '@/components/ui/Modal';
import Select from '@/components/ui/Select';
import { routes } from '@/lib/routes';

interface ClassroomOption {
    id: number;
    name: string;
    course_id: number | null;
    course: string | null;
}

interface CourseOption {
    id: number;
    title: string;
}

/**
 * The create-assignment dialog used by the assignments index and class pages.
 *
 * @param props - Dialog state, the classes and courses to choose from, and callbacks.
 * @param props.open - Whether the dialog is visible.
 * @param props.classrooms - Classes an assignment can be set for.
 * @param props.courses - Courses an assignment can be attached to.
 * @param props.defaultClassroomId - Class preselected when the dialog opens, or null for none.
 * @param props.onClose - Called when the dialog closes.
 * @param props.onCreated - Called after an assignment is created successfully.
 * @returns The modal dialog, or nothing when closed.
 */
export default function CreateAssignmentModal({
    open,
    classrooms,
    courses,
    defaultClassroomId = null,
    onClose,
    onCreated,
}: {
    open: boolean;
    classrooms: ClassroomOption[];
    courses: CourseOption[];
    defaultClassroomId?: number | null;
    onClose: () => void;
    onCreated?: () => void;
}) {
    const form = useForm<{
        classroom_id: string;
        course_id: string;
        title: string;
        description: string;
        instructions: string;
        due_at: string;
        max_points: string;
        files: File[];
    }>({
        classroom_id: '',
        course_id: '',
        title: '',
        description: '',
        instructions: '',
        due_at: '',
        max_points: '20',
        files: [],
    });

    useEffect(() => {
        if (!open) {
            return;
        }

        const classroom =
            defaultClassroomId === null
                ? undefined
                : classrooms.find((row) => row.id === defaultClassroomId);

        form.reset();
        form.setData('classroom_id', classroom === undefined ? '' : String(classroom.id));

        if (classroom?.course_id != null) {
            form.setData('course_id', String(classroom.course_id));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    function chooseClassroom(value: string): void {
        form.setData('classroom_id', value);

        const classroom = classrooms.find((row) => String(row.id) === value);

        if (classroom?.course_id != null) {
            form.setData('course_id', String(classroom.course_id));
        }
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.post(routes.instructor.assignmentStore, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('title', 'description', 'instructions', 'due_at', 'files');
                onCreated?.();
                onClose();
            },
        });
    }

    return (
        <Modal
            open={open}
            title="New assignment"
            description="Set work for a class, or for a whole course when it does not belong to one class."
            onClose={onClose}
        >
            <form onSubmit={submit} className="flex flex-col gap-3">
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
                        <TextInput
                            id={id}
                            value={form.data.title}
                            onChange={(event) => form.setData('title', event.target.value)}
                            placeholder="Momentum problem set"
                            invalid={Boolean(form.errors.title)}
                        />
                    )}
                </Field>

                <Field label="Description" error={form.errors.description}>
                    {(id) => (
                        <TextArea
                            id={id}
                            rows={2}
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                        />
                    )}
                </Field>

                <Field label="Instructions" error={form.errors.instructions}>
                    {(id) => (
                        <TextArea
                            id={id}
                            rows={4}
                            value={form.data.instructions}
                            onChange={(event) => form.setData('instructions', event.target.value)}
                            placeholder="Questions and how the work will be marked."
                            invalid={Boolean(form.errors.instructions)}
                        />
                    )}
                </Field>

                <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
                    <Field label="Due date" error={form.errors.due_at}>
                        {(id) => (
                            <DateTimePicker
                                id={id}
                                mode="datetime"
                                value={form.data.due_at}
                                onChange={(value) => form.setData('due_at', value)}
                                invalid={Boolean(form.errors.due_at)}
                                placeholder="No due date"
                                ariaLabel="Due date and time"
                            />
                        )}
                    </Field>

                    <Field label="Max points" error={form.errors.max_points}>
                        {(id) => (
                            <TextInput
                                id={id}
                                type="number"
                                min={1}
                                max={1000}
                                value={form.data.max_points}
                                onChange={(event) => form.setData('max_points', event.target.value)}
                                invalid={Boolean(form.errors.max_points)}
                            />
                        )}
                    </Field>
                </div>

                <Field
                    label="Brief documents (optional)"
                    error={form.errors.files}
                    hint="Add up to 10 files, 10 MB each. Images and PDFs preview in the app; students can download any file."
                >
                    {(id) => (
                        <FilePicker
                            multiple
                            maxFiles={10}
                            files={form.data.files}
                            label="Add brief documents, or drag and drop them here"
                            accept="application/pdf,image/png,image/jpeg,image/webp,image/gif,.doc,.docx,.txt,.rtf,.ppt,.pptx,.xls,.xlsx,.csv"
                            disabled={form.processing}
                            onFilesChange={(files) => form.setData('files', files)}
                        />
                    )}
                </Field>

                <div className="flex flex-wrap items-center gap-2 border-t border-line pt-3">
                    <Button type="submit" variant="primary" loading={form.processing}>
                        {form.processing ? 'Creating…' : 'Create assignment'}
                    </Button>
                    <Button type="button" variant="quiet" onClick={onClose}>
                        Cancel
                    </Button>
                    <p className="meta w-full sm:w-auto">Students can submit an answer, a file, or both.</p>
                </div>
            </form>
        </Modal>
    );
}
