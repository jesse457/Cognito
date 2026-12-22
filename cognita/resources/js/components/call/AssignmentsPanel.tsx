import { CheckCircle, ClipboardText, DownloadSimple, Plus, X } from '@phosphor-icons/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { postForm } from '@/lib/http';
import DateTimePicker from '@/components/ui/DateTimePicker';
import FilePicker from '@/components/ui/FilePicker';
import { routes } from '@/lib/routes';
import { cn, formatMoment, pluralize } from '@/lib/utils';
import type { ClassAssignmentView } from '@/types';

interface AssignmentsPanelProps {
    open: boolean;
    classroomId: number;
    assignments: ClassAssignmentView[];
    onClose: () => void;
    onCreated: (assignment: ClassAssignmentView) => void;
}

const EMPTY_FORM = {
    title: '',
    description: '',
    instructions: '',
    due_at: '',
    max_points: '20',
    files: [] as File[],
};

/**
 * A panel for setting assignments during a call.
 *
 * The instructor can create an assignment from this panel without leaving
 * the call. Students see the new assignment in their dashboard.
 *
 * @param props - Panel state, assignments, and callbacks.
 * @param props.open - Whether the panel is open.
 * @param props.classroomId - The identifier of the class that the assignment is set for.
 * @param props.assignments - The assignments already set for the class.
 * @param props.onClose - Called when the panel closes.
 * @param props.onCreated - Called with the new assignment after it is created.
 * @returns The assignments panel, or null when closed.
 */
export default function AssignmentsPanel({
    open,
    classroomId,
    assignments,
    onClose,
    onCreated,
}: AssignmentsPanelProps) {
    const [form, setForm] = useState(EMPTY_FORM);
    const [composerOpen, setComposerOpen] = useState(assignments.length === 0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    if (!open) {
        return null;
    }

    function reset(): void {
        setForm(EMPTY_FORM);
        setError(null);
    }

    async function submit(event: FormEvent): Promise<void> {
        event.preventDefault();

        if (form.title.trim() === '') {
            setError('Add a title first.');

            return;
        }

        const body = new FormData();
        body.append('classroom_id', String(classroomId));
        body.append('title', form.title.trim());
        body.append('description', form.description);
        body.append('instructions', form.instructions);
        body.append('due_at', form.due_at);
        body.append('max_points', form.max_points);

        for (const file of form.files) {
            body.append('files[]', file);
        }

        setBusy(true);
        setError(null);

        try {
            const assignment = await postForm<ClassAssignmentView>(routes.instructor.assignments, body);

            onCreated(assignment);
            reset();
            setComposerOpen(false);
        } catch (caught) {
            setError(caught instanceof Error ? caught.message : 'The assignment could not be created.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <aside className="call-panel panel-in" aria-label="Assignments">
            <div className="flex items-center justify-between border-b border-stage-line px-3 py-2.5">
                <p className="flex items-center gap-1.5 text-[12px] font-semibold text-stage-ink">
                    <ClipboardText size={14} aria-hidden="true" />
                    Assignments
                    <span className="font-normal text-stage-ink/45">
                        {assignments.length === 0 ? 'No assignments yet.' : pluralize(assignments.length, 'assignment')}
                    </span>
                </p>
                <button
                    type="button"
                    onClick={onClose}
                    className="call-control h-11 min-w-11 px-2 sm:h-9 sm:min-w-9"
                    aria-label="Close assignments"
                >
                    <X size={14} aria-hidden="true" />
                </button>
            </div>

            <div className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto overscroll-contain p-3">
                {assignments.length === 0 ? (
                    <p className="px-1 py-4 text-center text-[12px] leading-relaxed text-stage-ink/40">
                        No work has been set yet. Create the first assignment below. Students will see it in their dashboard.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2">
                        {assignments.map((assignment) => (
                            <li key={assignment.id} className="rounded-xl border border-stage-ink/10 bg-stage-ink/5 p-2.5">
                                <div className="flex items-start gap-2">
                                    <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-stage-ink/10 text-stage-ink/60">
                                        <ClipboardText size={14} aria-hidden="true" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-[12px] font-semibold text-stage-ink">
                                            {assignment.title}
                                        </p>
                                        <p className="mt-0.5 text-[10.5px] text-stage-ink/45">
                                            {[
                                                assignment.due_at
                                                    ? `Due ${formatMoment(assignment.due_at)}`
                                                    : 'No due date',
                                                `${assignment.graded_count}/${assignment.submissions_count} graded`,
                                            ].join(' · ')}
                                        </p>
                                    </div>
                                    <span
                                        className={cn(
                                            'chip shrink-0',
                                            assignment.overdue ? 'chip-danger' : 'chip-neutral',
                                        )}
                                    >
                                        {assignment.overdue ? 'Overdue' : `${assignment.max_points} pts`}
                                    </span>
                                </div>
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {assignment.has_file ? (
                                        <a href={`${routes.instructor.assignmentBrief(assignment.id)}?download=1`} className="call-control min-h-10 px-3 text-[12px] sm:min-h-8">
                                            <DownloadSimple size={12} aria-hidden="true" />
                                            Brief
                                        </a>
                                    ) : null}
                                    <a href={routes.instructor.assignment(assignment.id)} className="call-control min-h-10 px-3 text-[12px] sm:min-h-8">
                                        Review
                                    </a>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {composerOpen ? (
                    <form onSubmit={(event) => void submit(event)} className="flex flex-col gap-2.5 rounded-xl border border-stage-ink/10 p-2.5">
                        <p className="flex items-center gap-1.5 text-[11px] font-semibold text-stage-ink">
                            <Plus size={13} aria-hidden="true" />
                            Set an assignment
                        </p>

                        <label className="flex flex-col gap-1">
                            <span className="text-[10px] font-medium text-stage-ink/45">Title</span>
                            <input
                                value={form.title}
                                onChange={(event) => setForm((current) => ({ ...current, title: event.target.value }))}
                                placeholder="Momentum problem set"
                                className="rounded-lg border border-stage-ink/15 bg-stage-ink/5 min-h-11 px-2.5 py-1.5 text-[16px] sm:min-h-9 sm:text-[13px] text-stage-ink placeholder:text-stage-ink/35 focus:border-stage-ink/40 focus:outline-none"
                            />
                        </label>

                        <label className="flex flex-col gap-1">
                            <span className="text-[10px] font-medium text-stage-ink/45">Description</span>
                            <textarea
                                value={form.description}
                                onChange={(event) =>
                                    setForm((current) => ({ ...current, description: event.target.value }))
                                }
                                rows={2}
                                placeholder="What students need to hand in."
                                className="resize-none rounded-lg border border-stage-ink/15 bg-stage-ink/5 min-h-11 px-2.5 py-1.5 text-[16px] sm:min-h-9 sm:text-[13px] text-stage-ink placeholder:text-stage-ink/35 focus:border-stage-ink/40 focus:outline-none"
                            />
                        </label>

                        <label className="flex flex-col gap-1">
                            <span className="text-[10px] font-medium text-stage-ink/45">Instructions</span>
                            <textarea
                                value={form.instructions}
                                onChange={(event) =>
                                    setForm((current) => ({ ...current, instructions: event.target.value }))
                                }
                                rows={3}
                                placeholder="Questions and how the work will be marked."
                                className="resize-none rounded-lg border border-stage-ink/15 bg-stage-ink/5 min-h-11 px-2.5 py-1.5 text-[16px] sm:min-h-9 sm:text-[13px] text-stage-ink placeholder:text-stage-ink/35 focus:border-stage-ink/40 focus:outline-none"
                            />
                        </label>

                        <div className="grid grid-cols-2 gap-2">
                            <label className="flex flex-col gap-1">
                                <span className="text-[10px] font-medium text-stage-ink/45">Due</span>
                                <DateTimePicker
                                    mode="datetime"
                                    value={form.due_at}
                                    onChange={(value) =>
                                        setForm((current) => ({ ...current, due_at: value }))
                                    }
                                    ariaLabel="Due date and time"
                                />
                            </label>
                            <label className="flex flex-col gap-1">
                                <span className="text-[10px] font-medium text-stage-ink/45">Max points</span>
                                <input
                                    type="number"
                                    min={1}
                                    max={1000}
                                    value={form.max_points}
                                    onChange={(event) =>
                                        setForm((current) => ({ ...current, max_points: event.target.value }))
                                    }
                                    className="rounded-lg border border-stage-ink/15 bg-stage-ink/5 min-h-11 px-2.5 py-1.5 text-[16px] sm:min-h-9 sm:text-[13px] text-stage-ink focus:border-stage-ink/40 focus:outline-none"
                                />
                            </label>
                        </div>

                        <div className="flex flex-col gap-1">
                            <span className="text-[10px] font-medium text-stage-ink/45">Brief documents (optional)</span>
                            <FilePicker
                                tone="stage"
                                multiple
                                maxFiles={10}
                                files={form.files}
                                label="Add brief documents"
                                disabled={busy}
                                onFilesChange={(files) => setForm((current) => ({ ...current, files }))}
                                accept="application/pdf,image/png,image/jpeg,image/webp,image/gif,.doc,.docx,.txt,.rtf,.ppt,.pptx,.xls,.xlsx,.csv"
                            />
                        </div>

                        {error !== null ? <p className="text-[11px] leading-relaxed text-stage-warn">{error}</p> : null}

                        <div className="flex gap-2">
                            <button
                                type="submit"
                                disabled={busy}
                                className="call-control call-control-on min-h-11 flex-1 justify-center px-3 text-[13px] sm:min-h-9"
                            >
                                <CheckCircle size={13} aria-hidden="true" />
                                {busy ? 'Creating…' : 'Create assignment'}
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    reset();
                                    setComposerOpen(false);
                                }}
                                className="call-control min-h-11 px-3 text-[13px] sm:min-h-9"
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                ) : (
                    <button
                        type="button"
                        onClick={() => setComposerOpen(true)}
                        className="call-control min-h-11 justify-center text-[13px] sm:min-h-9"
                    >
                        <Plus size={14} aria-hidden="true" />
                        New assignment
                    </button>
                )}
            </div>
        </aside>
    );
}
