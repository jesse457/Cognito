<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\AssignmentSubmissionStatus;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentDocument;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionDocument;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use App\Services\AssignmentService;
use App\Support\MediaDisk;
use App\Support\MediaResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lists, creates, updates, and deletes assignments for an instructor. It
 * also shows submissions and records grades for them.
 */
class AssignmentController extends Controller
{
    public function __construct(
        private AssignmentService $assignments,
    ) {}

    /**
     * Lists assignments created by or for classes owned by the instructor,
     * with optional search and filters.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with optional `q`, `classroom_id`, `course_id`, and `due` query values.
     * @return Response Inertia response rendering `Instructor/Assignments` with payload keys `assignments`, `classrooms`, `courses`, and `filters`. `assignments` is a paginator.
     */
    public function index(Request $request): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $search = trim((string) $request->query('q', ''));
        $classroomId = $request->integer('classroom_id') ?: null;
        $courseId = $request->integer('course_id') ?: null;
        $due = (string) $request->query('due', '');

        if (! in_array($due, ['overdue', 'upcoming', 'none'], true)) {
            $due = '';
        }

        $assignments = Assignment::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $query->where(fn ($inner) => $inner
                    ->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]));
            })
            ->when($classroomId !== null, fn ($query) => $query->where('classroom_id', $classroomId))
            ->when($courseId !== null, fn ($query) => $query->where('course_id', $courseId))
            ->when($due === 'overdue', fn ($query) => $query->whereNotNull('due_at')->where('due_at', '<', now()))
            ->when($due === 'upcoming', fn ($query) => $query->whereNotNull('due_at')->where('due_at', '>=', now()))
            ->when($due === 'none', fn ($query) => $query->whereNull('due_at'))
            ->where(function ($query) use ($instructor): void {
                $query->where('created_by', $instructor->getKey())
                    ->orWhereHas('classroom', fn ($classroom) => $classroom
                        ->where('instructor_id', $instructor->getKey()));
            })
            ->with(['classroom:id,name', 'course:id,title'])
            ->withCount([
                'submissions',
                'submissions as graded_count' => fn ($query) => $query->where('status', AssignmentSubmissionStatus::Graded),
            ])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Assignment $assignment): array => $this->summary($assignment));

        $classrooms = Classroom::query()
            ->where('instructor_id', $instructor->getKey())
            ->with('course:id,title')
            ->orderBy('name')
            ->get()
            ->map(static fn (Classroom $classroom): array => [
                'id' => (int) $classroom->getKey(),
                'name' => $classroom->name,
                'course_id' => $classroom->course_id === null ? null : (int) $classroom->course_id,
                'course' => $classroom->course?->title,
            ])
            ->values()
            ->all();

        $courses = Course::query()
            ->where('instructor_id', $instructor->getKey())
            ->orderBy('title')
            ->get(['id', 'title'])
            ->map(static fn (Course $course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
            ])
            ->values()
            ->all();

        return Inertia::render('Instructor/Assignments', [
            'assignments' => $assignments,
            'classrooms' => $classrooms,
            'courses' => $courses,
            'filters' => [
                'q' => $search,
                'classroom_id' => $classroomId,
                'course_id' => $courseId,
                'due' => $due,
            ],
        ]);
    }

    /**
     * Creates an assignment for a classroom or a course, with an optional
     * handout file.
     *
     * Creates the assignment record and stores the file when one is submitted.
     * Returns the assignment summary as JSON for JSON requests, or redirects
     * back with a success flash message. Returns a validation error on
     * `course_id` when neither a classroom nor a course is selected.
     *
     * @param  Request  $request  Validated assignment fields and optional handout file.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the assignment summary from summary().
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        /** @var array{classroom_id?: int|null, course_id?: int|null, title: string, description?: string|null, instructions?: string|null, due_at?: string|null, max_points?: int|null} $data */
        $data = $request->validate([
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'due_at' => ['nullable', 'date'],
            'max_points' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'file' => ['nullable', 'file', 'max:10240'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:10240'],
        ]);

        /** @var User $instructor */
        $instructor = $request->user();

        $classroom = isset($data['classroom_id'])
            ? Classroom::query()->findOrFail((int) $data['classroom_id'])
            : null;
        $course = isset($data['course_id'])
            ? Course::query()->findOrFail((int) $data['course_id'])
            : null;

        if ($classroom === null && $course === null) {
            return back()->withErrors([
                'course_id' => 'Please choose a class or a course for this assignment.',
            ]);
        }

        $this->authorize('create', [Assignment::class, $classroom, $course]);

        if ($classroom !== null && $course === null) {
            $course = $classroom->course;
        }

        $assignment = $this->assignments->create($instructor, $classroom, $course, $data, $this->uploadedFiles($request));

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $assignment->load(['classroom:id,name', 'course:id,title']);

            return response()->json(['data' => $this->summary($assignment)]);
        }

        return back()->with('success', 'The assignment was created.');
    }

    /**
     * Shows one assignment and its student submissions.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  Assignment  $assignment  Assignment to show.
     * @return Response Inertia response rendering `Instructor/Assignment` with payload keys `assignment`, `submissions`, and `update_url`.
     */
    public function show(Request $request, Assignment $assignment): Response
    {
        $this->authorize('view', $assignment);

        $assignment->load([
            'classroom:id,name',
            'course:id,title',
            'lesson:id,title',
            'documents',
            'submissions.student:id,name,email',
            'submissions.documents',
        ]);

        return Inertia::render('Instructor/Assignment', [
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
            'submissions' => $assignment->submissions
                ->map(fn (AssignmentSubmission $submission): array => [
                    'id' => (int) $submission->getKey(),
                    'student' => $submission->student?->name,
                    'email' => $submission->student?->email,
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
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Updates one assignment and redirects back with a success flash message.
     *
     * Writes the assignment record and replaces the handout file when one is
     * submitted.
     *
     * @param  Request  $request  Validated assignment fields and optional handout file.
     * @param  Assignment  $assignment  Assignment to update.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function update(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->authorize('update', $assignment);

        /** @var array{title: string, description?: string|null, instructions?: string|null, due_at?: string|null, max_points?: int|null} $data */
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'due_at' => ['nullable', 'date'],
            'max_points' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'file' => ['nullable', 'file', 'max:10240'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:10240'],
        ]);

        $this->assignments->update($assignment, $data, $this->uploadedFiles($request));

        return back()->with('success', 'The assignment was updated.');
    }

    /**
     * Deletes one assignment and redirects to the assignment list with a
     * success flash message.
     *
     * Deletes the handout file and the assignment record.
     *
     * @param  Assignment  $assignment  Assignment to delete.
     * @return RedirectResponse Redirects to the assignment index route with a `success` flash message.
     */
    public function destroy(Assignment $assignment): RedirectResponse
    {
        $this->authorize('delete', $assignment);

        $this->assignments->deleteHandout($assignment);
        $assignment->delete();

        return to_route('instructor.assignments.index')->with('success', 'The assignment was removed.');
    }

    /**
     * Records a grade and optional feedback for one submission and redirects
     * back with a success flash message.
     *
     * Writes the submission grade in the database. Aborts with 404 when the
     * submission does not belong to the assignment.
     *
     * @param  Request  $request  Validated grade and optional feedback.
     * @param  Assignment  $assignment  Assignment that owns the submission.
     * @param  AssignmentSubmission  $submission  Submission to grade.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function grade(Request $request, Assignment $assignment, AssignmentSubmission $submission): RedirectResponse
    {
        abort_unless((int) $submission->assignment_id === (int) $assignment->getKey(), 404);
        $this->authorize('grade', $submission);

        /** @var array{grade: int, feedback?: string|null} $data */
        $data = $request->validate([
            'grade' => ['required', 'integer', 'min:0', 'max:'.$assignment->max_points],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ]);

        /** @var User $instructor */
        $instructor = $request->user();
        $this->assignments->grade($instructor, $submission, $data);

        return back()->with('success', 'The submission was graded.');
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
     * Downloads the file attached to one student submission.
     *
     * No database records are written. Aborts with 404 when the submission
     * does not belong to the assignment or has no file.
     *
     * @param  Request  $request  Current request.
     * @param  Assignment  $assignment  Assignment that owns the submission.
     * @param  AssignmentSubmission  $submission  Submission file to download.
     * @return StreamedResponse Download response containing the submitted file.
     */
    public function file(Request $request, Assignment $assignment, AssignmentSubmission $submission): StreamedResponse
    {
        abort_unless((int) $submission->assignment_id === (int) $assignment->getKey(), 404);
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
     * Serves one document attached to a student submission.
     *
     * @param  Request  $request  Current request with an optional `download` flag.
     * @param  Assignment  $assignment  Assignment that owns the submission.
     * @param  AssignmentSubmission  $submission  Submission that owns the document.
     * @param  AssignmentSubmissionDocument  $document  Document to serve.
     * @return StreamedResponse Response containing the document, inline when previewable.
     */
    public function submissionDocument(
        Request $request,
        Assignment $assignment,
        AssignmentSubmission $submission,
        AssignmentSubmissionDocument $document,
    ): StreamedResponse {
        abort_unless((int) $submission->assignment_id === (int) $assignment->getKey(), 404);
        abort_unless((int) $document->assignment_submission_id === (int) $submission->getKey(), 404);
        $this->authorize('view', $submission);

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
     * Formats one assignment for list and JSON responses.
     *
     * @param  Assignment  $assignment  Assignment to format.
     * @return array<string, mixed>
     */
    private function summary(Assignment $assignment): array
    {
        return [
            'id' => (int) $assignment->getKey(),
            'title' => $assignment->title,
            'classroom' => $assignment->classroom?->name,
            'course' => $assignment->course?->title,
            'audience' => $assignment->audienceLabel(),
            'due_at' => $assignment->due_at?->toIso8601String(),
            'overdue' => $assignment->isOverdue(),
            'max_points' => (int) $assignment->max_points,
            'submissions_count' => (int) ($assignment->submissions_count ?? 0),
            'graded_count' => (int) ($assignment->graded_count ?? 0),
            'file_name' => $assignment->file_name,
            'mime_type' => $assignment->mime_type,
            'preview_kind' => MediaResponse::previewKind($assignment->mime_type, $assignment->file_name),
            'has_file' => $assignment->file_path !== null,
        ];
    }
}
