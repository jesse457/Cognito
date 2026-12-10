<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\User;
use App\Services\AssignmentService;
use App\Support\MediaDisk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The class assignments a student has to hand in. */
class AssignmentController extends Controller
{
    public function __construct(
        private AssignmentService $assignments,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('viewAny', Assignment::class);

        $assignments = Assignment::query()
            ->visibleToStudent($student)
            ->with([
                'classroom:id,name',
                'course:id,title',
                'submissionFor' => fn ($query) => $query->where('student_id', $student->getKey()),
            ])
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->get();

        $submitted = $assignments->filter(fn (Assignment $assignment): bool => $assignment->submissionFor !== null)->count();
        $graded = $assignments->filter(fn (Assignment $assignment): bool => ($assignment->submissionFor?->status?->isGraded() ?? false))->count();

        return Inertia::render('Student/Assignments', [
            'assignments' => $assignments
                ->map(fn (Assignment $assignment): array => $this->row($assignment))
                ->values()
                ->all(),
            'stats' => [
                'total' => $assignments->count(),
                'submitted' => $submitted,
                'graded' => $graded,
            ],
        ]);
    }

    public function show(Request $request, Assignment $assignment): Response
    {
        $this->authorize('view', $assignment);

        /** @var User $student */
        $student = $request->user();

        $assignment->load(['classroom:id,name', 'course:id,title', 'lesson:id,title']);
        $submission = $assignment->submissions()->where('student_id', $student->getKey())->first();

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
                'file_url' => $assignment->file_path === null
                    ? null
                    : route('student.assignments.brief', ['assignment' => $assignment->getKey()]),
                'url' => route('student.assignments.show', ['assignment' => $assignment->getKey()]),
            ],
            'submission' => $submission === null ? null : [
                'body' => $submission->body,
                'file_name' => $submission->file_name,
                'file_url' => $submission->file_path === null
                    ? null
                    : route('student.assignments.file', ['assignment' => $assignment->getKey()]),
                'status' => $submission->status->value,
                'grade' => $submission->grade,
                'feedback' => $submission->feedback,
                'submitted_at' => $submission->submitted_at?->toIso8601String(),
                'graded_at' => $submission->graded_at?->toIso8601String(),
            ],
            'submit_url' => route('student.assignments.submit', ['assignment' => $assignment->getKey()]),
        ]);
    }

    public function submit(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->authorize('submit', $assignment);

        /** @var User $student */
        $student = $request->user();

        /** @var array{body?: string|null} $data */
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'max:10240'],
        ]);

        if (blank($data['body'] ?? null) && ! $request->hasFile('file')) {
            return back()->withErrors(['body' => 'Write an answer or attach a file before submitting.']);
        }

        $this->assignments->submit($student, $assignment, $data, $request->file('file'));

        return to_route('student.assignments.show', ['assignment' => $assignment->getKey()])
            ->with('success', 'Assignment submitted.');
    }

    public function brief(Assignment $assignment): StreamedResponse
    {
        $this->authorize('view', $assignment);

        abort_if($assignment->file_path === null, 404);

        return MediaDisk::of(null)->download(
            $assignment->file_path,
            $assignment->file_name ?? 'assignment',
        );
    }

    public function file(Request $request, Assignment $assignment): StreamedResponse
    {
        /** @var User $student */
        $student = $request->user();

        $submission = $assignment->submissions()->where('student_id', $student->getKey())->firstOrFail();
        $this->authorize('view', $submission);

        abort_if($submission->file_path === null, 404);

        return MediaDisk::of(null)->download(
            $submission->file_path,
            $submission->file_name ?? 'submission',
        );
    }

    /** @return array<string, mixed> */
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
            'url' => route('student.assignments.show', ['assignment' => $assignment->getKey()]),
        ];
    }

    /** @return array<string, mixed>|null */
    private function submissionRow(?AssignmentSubmission $submission): ?array
    {
        if ($submission === null) {
            return null;
        }

        return [
            'id' => (int) $submission->getKey(),
            'body' => $submission->body,
            'file_name' => $submission->file_name,
            'file_url' => $submission->file_path === null
                ? null
                : route('student.assignments.file', ['assignment' => $submission->assignment_id]),
            'status' => $submission->status->value,
            'grade' => $submission->grade,
            'feedback' => $submission->feedback,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'graded_at' => $submission->graded_at?->toIso8601String(),
        ];
    }
}
