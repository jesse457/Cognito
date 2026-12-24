<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\AssignmentSubmissionStatus;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentDocument;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionDocument;
use App\Models\User;
use App\Services\AssignmentService;
use App\Support\MediaDisk;
use App\Support\MediaResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows class assignments to a student and records a student's submitted
 * answer or file.
 */
class AssignmentController extends Controller
{
    public function __construct(
        private AssignmentService $assignments,
    ) {}

    /**
     * Lists assignments visible to the signed-in student with any submission
     * they already made. No database records are written.
     *
     * @param  Request  $request  Request with an optional `q` search value.
     * @return Response Inertia response rendering `Student/Assignments` with payload keys `filters`, `assignments`, and `stats`. `assignments` is a paginator. `stats` contains total, submitted, and graded counts across all assignments.
     */
    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('viewAny', Assignment::class);

        $search = trim((string) $request->query('q', ''));
        $base = Assignment::query()->visibleToStudent($student);

        $stats = [
            'total' => (clone $base)->count(),
            'submitted' => (clone $base)
                ->whereHas('submissions', fn ($query) => $query->where('student_id', $student->getKey()))
                ->count(),
            'graded' => (clone $base)
                ->whereHas('submissions', fn ($query) => $query
                    ->where('student_id', $student->getKey())
                    ->where('status', AssignmentSubmissionStatus::Graded))
                ->count(),
        ];

        $assignments = $base
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';

                $query->where(function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(title) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$like])
                        ->orWhereHas('classroom', fn ($classroom) => $classroom
                            ->whereRaw('LOWER(name) LIKE ?', [$like]))
                        ->orWhereHas('course', fn ($course) => $course
                            ->whereRaw('LOWER(title) LIKE ?', [$like]));
                });
            })
            ->with([
                'classroom:id,name',
                'course:id,title',
                'submissionFor' => fn ($query) => $query->where('student_id', $student->getKey()),
            ])
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Assignment $assignment): array => $this->row($assignment));

        return Inertia::render('Student/Assignments', [
            'filters' => ['q' => $search],
            'assignments' => $assignments,
            'stats' => $stats,
        ]);
    }

    /**
     * Shows one assignment and the signed-in student's submission for it, when
     * one exists.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  Assignment  $assignment  Assignment to show.
     * @return Response Inertia response rendering `Student/Assignment` with payload keys `assignment`, `submission`, and `submit_url`.
     */
    public function show(Request $request, Assignment $assignment): Response
    {
        $this->authorize('view', $assignment);

        /** @var User $student */
        $student = $request->user();

        $assignment->load(['classroom:id,name', 'course:id,title', 'lesson:id,title', 'documents']);
        $submission = $assignment->submissions()->with('documents')->where('student_id', $student->getKey())->first();

        return Inertia::render('Student/Assignment', [
            'assignment' => [
                'id' => (int) $assignment->getKey(),
                'title' => $assignment->title,
                'description' => $assignment->description,
                'instructions' => $assignment->instructions,
                'classroom' => $assignment->classroom?->name,
                'course' => $assignment->course?->title,
                'audience' => $assignment->audienceLabel(),
                'lesson' => $assignment->lesson?->title,
                'due_at' => $assignment->due_at?->toIso8601String(),
                'overdue' => $assignment->isOverdue(),
                'max_points' => (int) $assignment->max_points,
                'file_name' => $assignment->file_name,
                'mime_type' => $assignment->mime_type,
                'preview_kind' => MediaResponse::previewKind($assignment->mime_type, $assignment->file_name),
                'has_file' => $assignment->file_path !== null,
                'documents' => $this->documentRows($assignment->documents),
            ],
            'submission' => $submission === null ? null : [
                'body' => $submission->body,
                'file_name' => $submission->file_name,
                'mime_type' => $submission->mime_type,
                'preview_kind' => MediaResponse::previewKind($submission->mime_type, $submission->file_name),
                'has_file' => $submission->file_path !== null,
                'documents' => $this->documentRows($submission->documents),
                'assignment_id' => (int) $assignment->getKey(),
                'status' => $submission->status->value,
                'grade' => $submission->grade,
                'feedback' => $submission->feedback,
                'submitted_at' => $submission->submitted_at?->toIso8601String(),
                'graded_at' => $submission->graded_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Submits the student's answer or attached file for one assignment and
     * redirects to the assignment page with a success flash message.
     *
     * Creates or replaces the submission record and stores the file when one
     * is submitted. Returns a validation error on `body` when neither an
     * answer nor a file is submitted.
     *
     * @param  Request  $request  Validated optional answer body and optional file.
     * @param  Assignment  $assignment  Assignment being submitted.
     * @return RedirectResponse Redirects to the assignment page with a `success` flash message.
     */
    public function submit(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->authorize('submit', $assignment);

        /** @var User $student */
        $student = $request->user();

        /** @var array{body?: string|null} $data */
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'max:10240'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:10240'],
        ]);

        $files = $this->uploadedFiles($request);

        if (blank($data['body'] ?? null) && $files === []) {
            return back()->withErrors(['body' => 'Please write an answer or attach a file before you submit.']);
        }

        if ($assignment->isOverdue()) {
            return back()->withErrors(['body' => 'The due date for this assignment has passed, so it can no longer be submitted.']);
        }

        $this->assignments->submit($student, $assignment, $data, $files);

        return to_route('student.assignments.show', ['assignment' => $assignment->getKey()])
            ->with('success', 'Your assignment was submitted.');
    }

    /**
     * Downloads the handout file attached to one assignment.
     *
     * No database records are written. Aborts with 404 when the assignment has
     * no file.
     *
     * @param  Request  $request  Current request with an optional `download` flag.
     * @param  Assignment  $assignment  Assignment whose handout file is served.
     * @return StreamedResponse Response containing the handout file, inline when previewable.
     */
    public function brief(Request $request, Assignment $assignment): StreamedResponse
    {
        $this->authorize('view', $assignment);

        abort_if($assignment->file_path === null, 404);

        return MediaResponse::response(
            MediaDisk::of(null),
            $assignment->file_path,
            $assignment->file_name,
            $assignment->mime_type,
            $request->boolean('download'),
        );
    }

    /**
     * Downloads the file attached to the signed-in student's own submission.
     *
     * No database records are written. Aborts with 404 when the student has no
     * submission or the submission has no file.
     *
     * @param  Request  $request  Current request.
     * @param  Assignment  $assignment  Assignment that owns the submission.
     * @return StreamedResponse Download response containing the submitted file.
     */
    public function file(Request $request, Assignment $assignment): StreamedResponse
    {
        /** @var User $student */
        $student = $request->user();

        $submission = $assignment->submissions()->where('student_id', $student->getKey())->firstOrFail();
        $this->authorize('view', $submission);

        abort_if($submission->file_path === null, 404);

        return MediaResponse::response(
            MediaDisk::of(null),
            $submission->file_path,
            $submission->file_name,
            $submission->mime_type,
            $request->boolean('download'),
        );
    }

    /**
     * Serves one document attached to an assignment brief.
     *
     * @param  Request  $request  Current request with an optional `download` flag.
     * @param  Assignment  $assignment  Assignment that owns the document.
     * @param  AssignmentDocument  $document  Document to serve.
     * @return StreamedResponse Response containing the document, inline when previewable.
     */
    public function document(Request $request, Assignment $assignment, AssignmentDocument $document): StreamedResponse
    {
        $this->authorize('view', $assignment);
        abort_unless((int) $document->assignment_id === (int) $assignment->getKey(), 404);

        return MediaResponse::response(
            MediaDisk::of(null),
            $document->path,
            $document->name,
            $document->mime_type,
            $request->boolean('download'),
        );
    }

    /**
     * Serves one document attached to the signed-in student's own submission.
     *
     * @param  Request  $request  Current request with an optional `download` flag.
     * @param  Assignment  $assignment  Assignment that owns the submission.
     * @param  AssignmentSubmissionDocument  $document  Document to serve.
     * @return StreamedResponse Response containing the document, inline when previewable.
     */
    public function submissionDocument(
        Request $request,
        Assignment $assignment,
        AssignmentSubmissionDocument $document,
    ): StreamedResponse {
        /** @var User $student */
        $student = $request->user();
        $this->authorize('view', $assignment);

        $submission = $assignment->submissions()->where('student_id', $student->getKey())->firstOrFail();
        $this->authorize('view', $submission);
        abort_unless((int) $document->assignment_submission_id === (int) $submission->getKey(), 404);

        return MediaResponse::response(
            MediaDisk::of(null),
            $document->path,
            $document->name,
            $document->mime_type,
            $request->boolean('download'),
        );
    }

    /**
     * Returns all uploaded files from the legacy single `file` field and the `files` array.
     *
     * @param  Request  $request  Current request.
     * @return list<UploadedFile>
     */
    private function uploadedFiles(Request $request): array
    {
        $files = $request->file('files', []);

        if ($files instanceof UploadedFile) {
            $files = [$files];
        } elseif (! is_array($files)) {
            $files = [];
        }

        $legacy = $request->file('file');

        if ($legacy instanceof UploadedFile) {
            $files[] = $legacy;
        }

        return array_values(array_filter($files, static fn ($file): bool => $file instanceof UploadedFile));
    }

    /**
     * Formats documents for Inertia payloads.
     *
     * @param  iterable<AssignmentDocument|AssignmentSubmissionDocument>  $documents  Documents to format.
     * @return list<array<string, mixed>>
     */
    private function documentRows(iterable $documents): array
    {
        $rows = [];

        foreach ($documents as $document) {
            $rows[] = [
                'id' => (int) $document->getKey(),
                'file_name' => $document->name,
                'mime_type' => $document->mime_type,
                'preview_kind' => MediaResponse::previewKind($document->mime_type, $document->name),
                'size' => (int) $document->size,
            ];
        }

        return $rows;
    }

    /**
     * Formats one assignment for the student assignment list.
     *
     * @param  Assignment  $assignment  Assignment to format.
     * @return array<string, mixed>
     */
    private function row(Assignment $assignment): array
    {
        return [
            'id' => (int) $assignment->getKey(),
            'title' => $assignment->title,
            'description' => $assignment->description,
            'classroom' => $assignment->classroom?->name,
            'course' => $assignment->course?->title,
            'audience' => $assignment->audienceLabel(),
            'file_name' => $assignment->file_name,
            'due_at' => $assignment->due_at?->toIso8601String(),
            'overdue' => $assignment->isOverdue(),
            'max_points' => (int) $assignment->max_points,
            'submission' => $this->submissionRow($assignment->submissionFor),
        ];
    }

    /**
     * Formats one submission for display, or returns null when there is no
     * submission.
     *
     * @param  AssignmentSubmission|null  $submission  Submission to format.
     * @return array<string, mixed>|null
     */
    private function submissionRow(?AssignmentSubmission $submission): ?array
    {
        if ($submission === null) {
            return null;
        }

        return [
            'id' => (int) $submission->getKey(),
            'body' => $submission->body,
            'file_name' => $submission->file_name,
            'has_file' => $submission->file_path !== null,
            'assignment_id' => (int) $submission->assignment_id,
            'status' => $submission->status->value,
            'grade' => $submission->grade,
            'feedback' => $submission->feedback,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'graded_at' => $submission->graded_at?->toIso8601String(),
        ];
    }
}
