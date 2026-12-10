import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import DateTimePicker from '@/components/ui/DateTimePicker';
import { Field, TextArea, TextInput } from '@/components/ui/Field';
import { routes } from '@/lib/routes';

interface AssignmentCreateProps {
    classroom: {
        id: number;
        name: string;
        course_id: number | null;
        course: string | null;
    };
}

/**
 * Create work for one class, on its own page.
 *
 * The class page used to carry this form inline; a dedicated page keeps
 * the class workspace about the class (roster, board, register) and gives
 * assignment creation room to breathe — especially on mobile.
 */
export default function AssignmentCreate({ classroom }: AssignmentCreateProps) {
    const form = useForm({
        classroom_id: String(classroom.id),
        title: '',
        description: '',
        instructions: '',
        due_at: '',
        max_points: '20',
        file: null as File | null,
    });

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.post(routes.instructor.assignments, {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title="New assignment" />

            <header>
                <p className="eyebrow">
                    {classroom.course ?? 'Standalone class'} · {classroom.name}
                </p>
                <h1 className="page-title mt-1">New assignment</h1>
                <p className="page-sub">
                    Set work for this class. Students see it in their class assignments and can submit from the
                    assignment page or inside the live class.
                </p>
            </header>

            <form onSubmit={submit} className="card flex max-w-2xl flex-col gap-4 p-4 sm:p-5">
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

                <Field label="Description" error={form.errors.description} hint="Optional. One or two lines students see first.">
                    {(id) => (
                        <TextArea
                            id={id}
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                            rows={2}
                        />
                    )}
                </Field>

                <Field label="Instructions" error={form.errors.instructions}>
                    {(id) => (
                        <TextArea
                            id={id}
                            value={form.data.instructions}
                            onChange={(event) => form.setData('instructions', event.target.value)}
                            placeholder="Questions and how the work will be marked."
                            rows={4}
                            invalid={Boolean(form.errors.instructions)}
                        />
                    )}
                </Field>

                <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
                    <Field label="Due" error={form.errors.due_at}>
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
                    label="Brief (optional)"
                    error={form.errors.file}
                    hint="Up to 10 MB. Attach a worksheet or PDF students can download."
                >
                    {(id) => (
                        <input
                            key={form.data.file ? 'picked' : 'empty'}
                            id={id}
                            type="file"
                            className="input w-full text-xs file:mr-3 file:rounded-full file:border-0 file:bg-brand/10 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-brand"
                            onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)}
                        />
                    )}
                </Field>

                <div className="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <Button type="submit" variant="primary" loading={form.processing}>
                        {form.processing ? 'Creating' : 'Create assignment'}
                    </Button>
                    <Link href={routes.instructor.classroom(classroom.id)} className="btn btn-quiet">
                        Cancel
                    </Link>
                    <p className="meta w-full sm:w-auto">
                        Students can submit an answer, a file, or both.
                    </p>
                </div>
            </form>
        </>
    );
}
