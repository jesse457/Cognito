import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ModalFooter from '@/components/ui/ModalFooter';
import { Field, TextInput } from '@/components/ui/Field';
import Modal from '@/components/ui/Modal';
import Select from '@/components/ui/Select';
import { routes } from '@/lib/routes';

/**
 * One course that a new class can be attached to.
 *
 * @property id - Unique identifier for the course.
 * @property title - The course title shown in the course selector.
 */
export interface CourseOption {
    id: number;
    title: string;
}

/**
 * A dialog for creating a new class.
 *
 * The same form is used on the instructor overview page and on the classes
 * index page, so a class can be created from either page.
 *
 * @param props - Dialog state, courses, and the close callback.
 * @param props.open - Whether the dialog is visible.
 * @param props.courses - The courses that the new class can be attached to.
 * @param props.onClose - Called when the dialog closes.
 * @returns The modal dialog, or nothing when closed.
 */
export default function NewClassModal({
    open,
    courses,
    onClose,
}: {
    open: boolean;
    courses: CourseOption[];
    onClose: () => void;
}) {
    const form = useForm({ name: '', course_id: '' as string });

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.post(routes.instructor.classrooms, {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                form.reset();
            },
        });
    }

    return (
        <Modal
            open={open}
            title="New class"
            description="A class can stand on its own. The class key, call, board, and materials work without a course."
            onClose={onClose}
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Class name" error={form.errors.name}>
                    {(id) => (
                        <TextInput
                            id={id}
                            value={form.data.name}
                            onChange={(event) => form.setData('name', event.target.value)}
                            placeholder="Physics Cohort A"
                            invalid={Boolean(form.errors.name)}
                        />
                    )}
                </Field>

                <Field label="Course (optional)" hint="You can attach a course later from the class settings." error={form.errors.course_id}>
                    {(id) => (
                        <Select
                            id={id}
                            value={form.data.course_id}
                            onChange={(course) => form.setData('course_id', course)}
                            invalid={Boolean(form.errors.course_id)}
                            options={[
                                { value: '', label: 'No course' },
                                ...courses.map((course) => ({ value: String(course.id), label: course.title })),
                            ]}
                        />
                    )}
                </Field>

                <ModalFooter
                    onCancel={onClose}
                    submitLabel="Create class"
                    busyLabel="Creating"
                    busy={form.processing}
                />
            </form>
        </Modal>
    );
}
