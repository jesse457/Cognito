import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CheckCircle, Clock, FileArrowUp } from '@phosphor-icons/react';
import AttachmentGallery from '@/components/assignments/AttachmentGallery';
import AttachmentPreview from '@/components/assignments/AttachmentPreview';
import FilePicker from '@/components/ui/FilePicker';
import { Field, TextArea } from '@/components/ui/Field';
import BackLink from '@/components/ui/BackLink';
import Breadcrumbs from '@/components/ui/Breadcrumbs';
import { routes } from '@/lib/routes';
import { cn, formatMoment } from '@/lib/utils';
import type { AssignmentDetailView, AssignmentSubmissionView } from '@/types';

/**
 * Props for the student assignment detail page.
 *
 * @property assignment - The assignment shown on the page.
 * @property submission - The student's submission, or null if none has been made.
 */
interface AssignmentProps {
    assignment: AssignmentDetailView;
    submission: AssignmentSubmissionView | null;
}

/**
 * The student assignment detail page.
 *
 * This page shows the assignment instructions and brief. The student can
 * submit a written answer or a file before the due date. After grading,
 * the page shows the grade and feedback.
 *
 * @param props.assignment - The assignment shown on the page.
 * @param props.submission - The student's submission, or null if none has been made.
 * @returns The assignment detail page.
 */
export default function StudentAssignment({ assignment, submission }: AssignmentProps) {
    const form = useForm<{ body: string; files: File[] }>({
        body: submission?.body ?? '',
        files: [],
    });
    const graded = submission?.status === 'graded';
    const duePassed =
        assignment.overdue ||
        (assignment.due_at !== null && new Date(assignment.due_at).getTime() <= Date.now());

    function submit(): void {
        if (duePassed) {
            return;
        }

        form.post(routes.student.assignmentSubmit(assignment.id), { forceFormData: true, preserveScroll: true });
    }

    return (
        <>
            <Head title={assignment.title} />

            <Breadcrumbs
                items={[
                    { label: 'Assignments', href: routes.student.assignments },
                    { label: assignment.title },
                ]}
            />

            <header className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="eyebrow">{assignment.audience ?? assignment.classroom ?? assignment.course ?? 'Course'}</p>
                    <h1 className="page-title mt-1.5">{assignment.title}</h1>
                    <p className="page-sub max-w-[70ch]">
                        {assignment.description ?? 'Complete the work below and submit it to your instructor.'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {graded ? (
                        <span className="chip chip-live">
                            <CheckCircle size={12} weight="fill" aria-hidden="true" />
                            Graded · {submission?.grade}/{assignment.max_points}
                        </span>
                    ) : submission ? (
                        <span className="chip chip-brand">Submitted</span>
                    ) : (
                        <span className={cn('chip', assignment.overdue ? 'chip-danger' : 'chip-neutral')}>
                            <Clock size={12} aria-hidden="true" />
                            {assignment.overdue ? 'Overdue' : 'To do'}
                        </span>
                    )}
                    {assignment.due_at ? <span className="chip chip-neutral">Due {formatMoment(assignment.due_at)}</span> : null}
                </div>
            </header>

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <section className="flex flex-col gap-4">
                    <div className="card overflow-hidden">
                        <div className="card-head">
                            <div>
                                <p className="eyebrow">Brief</p>
                                <h2 className="section-title mt-1">Instructions</h2>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {assignment.lesson ? <span className="chip chip-neutral">{assignment.lesson}</span> : null}
                            </div>
                        </div>
                        <div className="px-4 py-4">
                            <p className="max-w-[75ch] text-[13.5px] leading-[1.8] whitespace-pre-wrap text-ink">
                                {assignment.instructions ?? assignment.description ?? 'No extra instructions were added.'}
                            </p>
                        </div>
                        {(assignment.documents ?? []).length > 0 || assignment.has_file ? (
                            <div className="border-t border-line px-4 py-4">
                                <p className="eyebrow mb-2">Attached brief</p>
                                {(assignment.documents ?? []).length > 0 ? (
                                    <AttachmentGallery
                                        documents={assignment.documents ?? []}
                                        urlFor={(document) =>
                                            routes.student.assignmentDocument(assignment.id, document.id)
                                        }
                                    />
                                ) : (
                                    <AttachmentPreview
                                        fileName={assignment.file_name}
                                        kind={assignment.preview_kind}
                                        url={routes.student.assignmentBrief(assignment.id)}
                                        title={`${assignment.title} brief`}
                                    />
                                )}
                            </div>
                        ) : null}
                    </div>

                    {graded ? (
                        <div className="card overflow-hidden">
                            <div className="card-head">
                                <div>
                                    <p className="eyebrow">Result</p>
                                    <h2 className="section-title mt-1">Feedback</h2>
                                </div>
                                <span className="chip chip-live">
                                    {submission?.grade}/{assignment.max_points}
                                </span>
                            </div>
                            <div className="px-4 py-4">
                                <p className="text-[13px] leading-relaxed whitespace-pre-wrap text-ink">
                                    {submission?.feedback ?? 'No written feedback was added.'}
                                </p>
                                {submission?.body ? (
                                    <div className="mt-4 rounded-lg border border-line bg-surface-sunken/40 p-3">
                                        <p className="eyebrow">Your answer</p>
                                        <p className="mt-1.5 text-[12.5px] leading-relaxed whitespace-pre-wrap text-ink-muted">
                                            {submission.body}
                                        </p>
                                    </div>
                                ) : null}
                                {submission !== null && ((submission.documents ?? []).length > 0 || submission.has_file) ? (
                                    <div className="mt-4">
                                        <p className="eyebrow mb-2">Your files</p>
                                        {(submission.documents ?? []).length > 0 ? (
                                            <AttachmentGallery
                                                documents={submission.documents ?? []}
                                                urlFor={(document) =>
                                                    routes.student.assignmentSubmissionDocument(
                                                        submission.assignment_id,
                                                        document.id,
                                                    )
                                                }
                                            />
                                        ) : (
                                            <AttachmentPreview
                                                fileName={submission.file_name}
                                                kind={submission.preview_kind ?? null}
                                                url={routes.student.assignmentFile(submission.assignment_id)}
                                                title={`${assignment.title} submission`}
                                            />
                                        )}
                                    </div>
                                ) : null}
                            </div>
                        </div>
                    ) : (
                        <form
                            onSubmit={(event) => { event.preventDefault(); submit(); }}
                            className="card flex flex-col gap-4 p-4"
                        >
                            <div>
                                <p className="eyebrow">Your submission</p>
                                <h2 className="section-title mt-1">Hand in your work</h2>
                            </div>
                            {duePassed ? (
                                <p role="alert" className="rounded-lg border border-danger/25 bg-danger-soft/60 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-danger">
                                    The due date has passed. Submissions are closed for this assignment
                                    {assignment.due_at ? <> ({formatMoment(assignment.due_at)})</> : null}.
                                </p>
                            ) : null}
                            <Field label="Answer" error={form.errors.body} hint="Write your answer here, or attach a file below.">
                                {(id) => (
                                    <TextArea
                                        id={id}
                                        rows={8}
                                        value={form.data.body}
                                        onChange={(event) => form.setData('body', event.target.value)}
                                        placeholder="Type your answer…"
                                        disabled={duePassed}
                                    />
                                )}
                            </Field>
                            <Field
                                label="Files (optional)"
                                error={form.errors.files}
                                hint="Add up to 10 files, 10 MB each. Images and PDFs preview here; other files can be downloaded."
                            >
                                {(id) => (
                                    <FilePicker
                                        multiple
                                        maxFiles={10}
                                        files={form.data.files}
                                        label="Add files to attach, or drag and drop them here"
                                        accept="application/pdf,image/png,image/jpeg,image/webp,image/gif,.doc,.docx,.txt,.rtf,.ppt,.pptx,.xls,.xlsx,.csv"
                                        disabled={duePassed || form.processing}
                                        onFilesChange={(files) => form.setData('files', files)}
                                    />
                                )}
                            </Field>
                            <div className="flex flex-wrap items-center gap-3">
                                <button type="submit" disabled={form.processing || duePassed} className="btn btn-primary">
                                    {duePassed
                                        ? 'Submissions closed'
                                        : submission
                                          ? 'Update submission'
                                          : 'Submit assignment'}
                                    {!duePassed ? <ArrowRight size={15} weight="bold" aria-hidden="true" /> : null}
                                </button>
                            </div>
                            {submission !== null && ((submission.documents ?? []).length > 0 || submission.has_file) ? (
                                <div>
                                    <p className="eyebrow mb-2">Your files</p>
                                    {(submission.documents ?? []).length > 0 ? (
                                        <AttachmentGallery
                                            documents={submission.documents ?? []}
                                            urlFor={(document) =>
                                                routes.student.assignmentSubmissionDocument(
                                                    submission.assignment_id,
                                                    document.id,
                                                )
                                            }
                                        />
                                    ) : (
                                        <AttachmentPreview
                                            fileName={submission.file_name}
                                            kind={submission.preview_kind ?? null}
                                            url={routes.student.assignmentFile(submission.assignment_id)}
                                            title={`${assignment.title} submission`}
                                        />
                                    )}
                                </div>
                            ) : null}
                        </form>
                    )}
                </section>

                <aside className="card p-4">
                    <p className="eyebrow flex items-center gap-1.5">
                        <FileArrowUp size={13} aria-hidden="true" />
                        Details
                    </p>
                    <dl className="mt-3 flex flex-col gap-3 text-[12.5px]">
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-ink-muted">Maximum mark</dt>
                            <dd className="font-medium tabular-nums">{assignment.max_points}</dd>
                        </div>
                        <div className="flex items-center justify-between gap-3">
                            <dt className="text-ink-muted">Due</dt>
                            <dd className="font-medium">{assignment.due_at ? formatMoment(assignment.due_at) : 'No deadline'}</dd>
                        </div>
                        {submission?.submitted_at ? (
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-ink-muted">Submitted</dt>
                                <dd className="font-medium">{formatMoment(submission.submitted_at)}</dd>
                            </div>
                        ) : null}
                    </dl>
                    <BackLink fallback={routes.student.assignments} className="btn btn-quiet mt-4 w-full justify-start">
                        <ArrowLeft size={15} aria-hidden="true" />
                        All assignments
                    </BackLink>
                </aside>
            </div>
        </>
    );
}
