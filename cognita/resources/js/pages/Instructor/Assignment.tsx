import { Head, router, useForm } from "@inertiajs/react";
import { CheckCircle, PencilSimple, Trash } from "@phosphor-icons/react";
import AttachmentGallery from "@/components/assignments/AttachmentGallery";
import AttachmentPreview from "@/components/assignments/AttachmentPreview";
import ConfirmDialog from "@/components/ui/ConfirmDialog";
import DateTimePicker from "@/components/ui/DateTimePicker";
import type { ConfirmRequest } from "@/components/ui/ConfirmDialog";
import FilePicker from "@/components/ui/FilePicker";
import { Field, TextArea, TextInput } from "@/components/ui/Field";
import Breadcrumbs from "@/components/ui/Breadcrumbs";
import { cn, formatMoment } from "@/lib/utils";
import { routes } from "@/lib/routes";
import { useState } from "react";
import type { AssignmentDetailView, AssignmentSubmissionView } from "@/types";
import PageHeader from "@/components/ui/PageHeader";
import Button from "@/components/ui/Button";
import Modal from "@/components/ui/Modal";
import ModalFooter from "@/components/ui/ModalFooter";

/**
 * Props for the instructor assignment detail page.
 *
 * @property assignment - The assignment being reviewed and edited.
 * @property submissions - Student submissions for the assignment.
 */
interface AssignmentProps {
    assignment: AssignmentDetailView;
    submissions: AssignmentSubmissionView[];
}

/**
 * Shows one student submission with grade and feedback fields.
 *
 * @param props.assignment - The assignment the submission belongs to.
 * @param props.submission - The student submission.
 * @returns The submission card.
 */
function SubmissionCard({
    assignment,
    submission,
}: {
    assignment: AssignmentDetailView;
    submission: AssignmentSubmissionView;
}) {
    const form = useForm({
        grade: submission.grade?.toString() ?? "",
        feedback: submission.feedback ?? "",
    });

    function grade(): void {
        form.patch(
            routes.instructor.assignmentGrade(assignment.id, submission.id),
            { preserveScroll: true },
        );
    }

    return (
        <li className="card overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <div>
                    <p className="text-[13.5px] font-semibold">
                        {submission.student ?? "Student"}
                    </p>
                    <p className="meta mt-0.5">{submission.email}</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <span
                        className={cn(
                            "chip",
                            submission.status === "graded"
                                ? "chip-live"
                                : "chip-brand",
                        )}
                    >
                        {submission.status === "graded" ? (
                            <CheckCircle
                                size={12}
                                weight="fill"
                                aria-hidden="true"
                            />
                        ) : null}
                        {submission.status === "graded"
                            ? `Graded · ${submission.grade}/${assignment.max_points}`
                            : "Submitted"}
                    </span>
                    <span className="meta">
                        {submission.submitted_at
                            ? formatMoment(submission.submitted_at)
                            : ""}
                    </span>
                </div>
            </div>

            <div className="flex flex-col gap-3 px-4 py-3">
                {submission.body ? (
                    <div>
                        <p className="eyebrow">Answer</p>
                        <p className="mt-1 max-w-[75ch] text-[12.5px] leading-relaxed whitespace-pre-wrap text-ink">
                            {submission.body}
                        </p>
                    </div>
                ) : null}
                {(submission.documents ?? []).length > 0 ? (
                    <AttachmentGallery
                        documents={submission.documents ?? []}
                        urlFor={(document) =>
                            routes.instructor.assignmentSubmissionDocument(
                                assignment.id,
                                submission.id,
                                document.id,
                            )
                        }
                    />
                ) : submission.has_file ? (
                    <AttachmentPreview
                        fileName={submission.file_name}
                        kind={submission.preview_kind ?? null}
                        url={routes.instructor.assignmentFile(
                            assignment.id,
                            submission.id,
                        )}
                        title={`${submission.student ?? "Student"} submission`}
                    />
                ) : null}
            </div>

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    grade();
                }}
                className="flex flex-col gap-3 border-t border-line bg-surface-sunken/40 px-4 py-3"
            >
                <div className="grid gap-3 sm:grid-cols-[140px_minmax(0,1fr)]">
                    <Field
                        label={`Grade / ${assignment.max_points}`}
                        error={form.errors.grade}
                    >
                        {(id) => (
                            <TextInput
                                id={id}
                                type="number"
                                min={0}
                                max={assignment.max_points}
                                value={form.data.grade}
                                onChange={(event) =>
                                    form.setData("grade", event.target.value)
                                }
                            />
                        )}
                    </Field>
                    <Field label="Feedback" error={form.errors.feedback}>
                        {(id) => (
                            <TextArea
                                id={id}
                                rows={2}
                                value={form.data.feedback}
                                onChange={(event) =>
                                    form.setData("feedback", event.target.value)
                                }
                                placeholder="Write what went well and what the student should improve…"
                            />
                        )}
                    </Field>
                </div>
                <button
                    type="submit"
                    disabled={form.processing}
                    className="btn btn-primary btn-sm w-fit"
                >
                    {submission.status === "graded"
                        ? "Update grade"
                        : "Save grade"}
                </button>
            </form>
        </li>
    );
}

/**
 * The instructor assignment detail page.
 *
 * This page lists student submissions, lets the instructor record a
 * grade and feedback for each submission, and contains a form to edit
 * the assignment.
 *
 * @param props.assignment - The assignment being reviewed and edited.
 * @param props.submissions - Student submissions for the assignment.
 * @returns The assignment detail page.
 */
export default function InstructorAssignment({
    assignment,
    submissions,
}: AssignmentProps) {
    const form = useForm<{
        title: string;
        description: string;
        instructions: string;
        due_at: string;
        max_points: string;
        files: File[];
    }>({
        title: assignment.title,
        description: assignment.description ?? "",
        instructions: assignment.instructions ?? "",
        due_at: assignment.due_at?.slice(0, 16) ?? "",
        max_points: assignment.max_points.toString(),
        files: [],
    });
    const [confirm, setConfirm] = useState<ConfirmRequest | null>(null);
    const [updateAssignment, setUpdateAssignment] = useState(false);

    function update(): void {
        form.patch(routes.instructor.assignmentUpdate(assignment.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setUpdateAssignment(false),
        });
    }

    return (
        <>
            <Head title={assignment.title} />

            <Breadcrumbs
                items={[
                    {
                        label: "Assignments",
                        href: routes.instructor.assignments,
                    },
                    { label: assignment.title },
                ]}
            />
            <PageHeader
                eyebrow={
                    assignment.audience ??
                    assignment.classroom ??
                    assignment.course ??
                    "Course"
                }
                title={assignment.title}
                description={
                    assignment.description ??
                    "Review and grade the work handed in by your students."
                }
                actions={
                    <>
                        <span className="chip chip-brand">
                            {submissions.length} submissions
                        </span>
                        {assignment.due_at ? (
                            <span className="chip chip-neutral">
                                Due {formatMoment(assignment.due_at)}
                            </span>
                        ) : null}
                        <button
                            type="button"
                            className="btn btn-outline btn-sm text-danger"
                            onClick={() =>
                                setConfirm({
                                    title: `Delete “${assignment.title}”?`,
                                    description:
                                        "The assignment and its submissions will be removed.",
                                    confirmLabel: "Delete assignment",
                                    tone: "danger",
                                    onConfirm: () =>
                                        router.delete(
                                            routes.instructor.assignment(
                                                assignment.id,
                                            ),
                                        ),
                                })
                            }
                        >
                            <Trash size={14} aria-hidden="true" />
                            Delete
                        </button>
                        <Button
                            variant="primary"
                            onClick={() => setUpdateAssignment(true)}
                        >
                            <PencilSimple
                                size={16}
                                weight="bold"
                                aria-hidden="true"
                            />
                            Edit assignment
                        </Button>
                    </>
                }
            />

            <div>
                <section
                    className="flex flex-col gap-4"
                    aria-labelledby="submissions-heading"
                >
                    {assignment.has_file ? (
                        <div className="card overflow-hidden">
                            <div className="card-head">
                                <div>
                                    <p className="eyebrow">Brief</p>
                                    <h2 className="section-title mt-1">
                                        Attached files
                                    </h2>
                                </div>
                                <span className="chip chip-neutral">
                                    {(assignment.documents ?? []).length}
                                </span>
                            </div>
                            <div className="px-4 py-4">
                                {(assignment.documents ?? []).length > 0 ? (
                                    <AttachmentGallery
                                        documents={assignment.documents ?? []}
                                        urlFor={(document) =>
                                            routes.instructor.assignmentDocument(
                                                assignment.id,
                                                document.id,
                                            )
                                        }
                                    />
                                ) : (
                                    <AttachmentPreview
                                        fileName={assignment.file_name}
                                        kind={assignment.preview_kind}
                                        url={routes.instructor.assignmentBrief(
                                            assignment.id,
                                        )}
                                        title={`${assignment.title} brief`}
                                    />
                                )}
                            </div>
                        </div>
                    ) : null}
                    <h2 id="submissions-heading" className="section-title">
                        Submissions
                    </h2>
                    {submissions.length === 0 ? (
                        <div className="card p-4 text-[13px] text-ink-muted">
                            No one has submitted yet.
                        </div>
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {submissions.map((submission) => (
                                <SubmissionCard
                                    key={submission.id}
                                    assignment={assignment}
                                    submission={submission}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <Modal
                open={updateAssignment}
                title="Edit assignment"
                description="Update the assignment details, due date, and brief documents."
                onClose={() => setUpdateAssignment(false)}
            >
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        update();
                    }}
                    className="flex flex-col gap-3"
                >
                    <Field label="Title" error={form.errors.title}>
                        {(id) => (
                            <TextInput
                                id={id}
                                value={form.data.title}
                                onChange={(event) => form.setData('title', event.target.value)}
                            />
                        )}
                    </Field>
                    <Field label="Description" error={form.errors.description}>
                        {(id) => (
                            <TextArea
                                id={id}
                                rows={3}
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
                            />
                        )}
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Due date" error={form.errors.due_at}>
                            {(id) => (
                                <DateTimePicker
                                    id={id}
                                    mode="datetime"
                                    value={form.data.due_at}
                                    onChange={(value) => form.setData('due_at', value)}
                                    invalid={Boolean(form.errors.due_at)}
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
                                    value={form.data.max_points}
                                    onChange={(event) => form.setData('max_points', event.target.value)}
                                />
                            )}
                        </Field>
                    </div>
                    <Field
                        label={(assignment.documents ?? []).length > 0 ? 'Replace brief documents' : 'Brief documents (optional)'}
                        error={form.errors.files}
                        hint="Add up to 10 files, 10 MB each. Adding files here replaces the current brief documents."
                    >
                        {() => (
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
                    <ModalFooter
                        onCancel={() => setUpdateAssignment(false)}
                        submitLabel="Save changes"
                        busyLabel="Saving"
                        busy={form.processing}
                    />
                </form>
            </Modal>

            <ConfirmDialog request={confirm} onClose={() => setConfirm(null)} />
        </>
    );
}
