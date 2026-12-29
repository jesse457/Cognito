<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\AssignmentSubmissionStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Concerns\PaginatesCollections;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClassroomRequest;
use App\Http\Requests\UpdateClassroomRequest;
use App\Models\Assignment;
use App\Models\CallSession;
use App\Models\ClassDocument;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AttendanceTracker;
use App\Services\BoardSessions;
use App\Services\ClassroomAccess;
use App\Services\DrawPermissions;
use App\Support\HumanTime;
use App\Support\MediaResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages classrooms owned by an instructor, including their join keys,
 * students, sessions, assignments, and materials.
 */
class ClassroomController extends Controller
{
    use PaginatesCollections;

    /** Number of rows shown per page in the class detail lists. */
    private const LIST_PER_PAGE = 5;

    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly AttendanceTracker $attendance,
        private readonly BoardSessions $rooms,
        private readonly DrawPermissions $draw,
    ) {}

    /**
     * Lists classrooms owned by the instructor, with optional search, course,
     * and live state filters.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with optional `q`, `course`, and `status` query values.
     * @return Response Inertia response rendering `Instructor/Classrooms` with payload keys `filters`, `stats`, `courses`, and `classrooms`. `stats` contains classes, students, live, and unassigned; `classrooms` is a paginator.
     */
    public function index(Request $request): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('viewAny', Classroom::class);

        $classrooms = $this->access->forInstructor($instructor);
        $classrooms->loadCount('documents');
        $ids = $classrooms->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $liveIds = $this->rooms->liveAmong($ids);
        $inCall = $this->attendance->presentNowByClassroom($ids);
        $history = $this->roomHistory($ids);

        $term = mb_strtolower(trim((string) $request->query('q', '')));
        $courseId = $request->integer('course') ?: null;
        $status = (string) $request->query('status', 'all');

        $filtered = $classrooms->filter(function (Classroom $classroom) use ($term, $courseId, $status, $liveIds): bool {
            $live = in_array((int) $classroom->getKey(), $liveIds, true);

            if ($courseId !== null && (int) $classroom->course_id !== $courseId) {
                return false;
            }

            if ($status === 'live' && ! $live) {
                return false;
            }

            if ($status === 'idle' && $live) {
                return false;
            }

            if ($term === '') {
                return true;
            }

            $haystack = mb_strtolower(implode(' ', array_filter([
                $classroom->name,
                $classroom->join_code,
                $classroom->course?->title,
            ])));

            return str_contains($haystack, $term);
        });

        $courses = $instructor->courses()
            ->withCount('classrooms')
            ->orderBy('title')
            ->get()
            ->map(static fn ($course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'classes' => (int) $course->classrooms_count,
            ])
            ->values()
            ->all();

        return Inertia::render('Instructor/Classrooms', [
            'filters' => [
                'q' => (string) $request->query('q', ''),
                'course' => $courseId,
                'status' => in_array($status, ['all', 'live', 'idle'], true) ? $status : 'all',
            ],
            'stats' => [
                'classes' => $classrooms->count(),
                'students' => (int) $classrooms->sum('memberships_count'),
                'live' => count($liveIds),
                'unassigned' => $classrooms->whereNull('course_id')->count(),
            ],
            'courses' => $courses,
            'classrooms' => $this->paginateCollection($filtered, $request)
                ->through(function (Classroom $classroom) use ($liveIds, $inCall, $history): array {
                    $id = (int) $classroom->getKey();

                    return [
                        'id' => $id,
                        'name' => $classroom->name,
                        'join_code' => $classroom->join_code,
                        'course' => $classroom->course?->title,
                        'members' => (int) $classroom->memberships_count,
                        'materials' => (int) $classroom->documents_count,
                        'live' => in_array($id, $liveIds, true),
                        'in_call' => (int) ($inCall[$id] ?? 0),
                        'last_session' => $this->lastSessionLabel($classroom, $liveIds, $history),
                    ];
                }),
        ]);
    }

    /**
     * Shows one classroom with its students, payment totals, attendance for
     * one day, sessions, assignments, and materials.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with an optional `date` query value.
     * @param  Classroom  $classroom  Classroom to show.
     * @return Response Inertia response rendering `Instructor/Classroom` with payload keys `classroom`, `students`, `payment`, `attendance`, `courses`, `sessions`, `assignments`, and `materials`. `students`, `sessions`, and `assignments` are paginated lists of five rows.
     */
    public function show(Request $request, Classroom $classroom): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('viewManagedClass', $classroom);

        $classroom->load([
            'course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions',
            'course.enrollments',
            'board',
            'memberships.student:id,name,email',
        ]);

        $date = $this->attendance->date($request->query('date'));
        $report = $this->attendance->report($classroom, $date);
        $attendanceByStudent = collect($report['rows'])->keyBy('id');

        $memberIds = $classroom->memberships->pluck('student_id');
        $courseEnrollments = $classroom->course?->enrollments
            ?->filter(fn ($enrollment): bool => $memberIds->contains($enrollment->student_id))
            ->keyBy('student_id') ?? collect();

        $paid = $courseEnrollments->filter(fn ($enrollment): bool => $enrollment->isPaid())->count();
        $pending = $courseEnrollments->filter(fn ($enrollment): bool => $enrollment->isPending())->count();

        $materialRows = $classroom->documents()
            ->orderByDesc('created_at')
            ->get()
            ->map(static fn (ClassDocument $document): array => [
                ...$document->materialReference(),
                'added' => HumanTime::ago($document->created_at),
            ])
            ->values();

        return Inertia::render('Instructor/Classroom', [
            'classroom' => [
                'id' => (int) $classroom->getKey(),
                'name' => $classroom->name,
                'join_code' => $classroom->join_code,
                'course_id' => $classroom->course_id === null ? null : (int) $classroom->course_id,
                'course' => $classroom->course?->title,
                'requires_payment' => $classroom->requiresPayment(),
                'price_label' => $classroom->requiresPayment() ? $classroom->course?->priceLabel() : null,
                'requires_school_id' => $classroom->requiresSchoolId(),
                'school_id_label' => $classroom->school_id_label,
                'created_at' => $classroom->created_at?->toDateString(),
                'board' => [
                    'surface' => $classroom->board?->surface->value ?? 'canvas',
                    'has_document' => (bool) $classroom->board?->hasDocument(),
                ],
            ],
            'students' => $this->students($classroom, $attendanceByStudent, $courseEnrollments),
            'payment' => [
                'required' => $classroom->requiresPayment(),
                'price_label' => $classroom->requiresPayment() ? $classroom->course?->priceLabel() : null,
                'paid' => $paid,
                'pending' => $pending,
                'locked' => max(0, $classroom->memberships->count() - $paid),
            ],
            'attendance' => [
                'date' => $report['date'],
                'date_label' => $report['date_label'],
                'present' => $report['present'],
                'absent' => $report['absent'],
            ],
            'courses' => $instructor->courses()
                ->orderBy('title')
                ->get(['id', 'title'])
                ->map(static fn ($course): array => ['id' => (int) $course->getKey(), 'title' => $course->title])
                ->values()
                ->all(),
            'sessions' => $this->sessions($classroom),
            'assignments' => $this->assignments($classroom),
            'materials' => $this->paginateCollection(
                $materialRows,
                $request,
                self::LIST_PER_PAGE,
                'materials_page',
            ),
            'material_options' => $materialRows->all(),
        ]);
    }

    /**
     * Sets whether one student may draw on the board during live sessions.
     *
     * Writes the drawing permission in the permission store and creates the
     * board record when needed. Returns the permission and board state as JSON
     * for JSON requests, or redirects back with a success flash message.
     *
     * @param  Request  $request  Request with a validated `can_draw` boolean.
     * @param  Classroom  $classroom  Classroom that owns the board.
     * @param  User  $student  Student whose drawing permission is changed.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with `student_id`, `can_draw`, and `board`.
     */
    public function updateDrawing(Request $request, Classroom $classroom, User $student): JsonResponse|RedirectResponse
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('manageDrawing', $classroom);

        /** @var array{can_draw: bool} $data */
        $data = $request->validate([
            'can_draw' => ['required', 'boolean'],
        ]);

        $membership = $classroom->memberships()
            ->where('student_id', $student->getKey())
            ->firstOrFail();

        $allowed = $this->draw->set(
            (int) $classroom->getKey(),
            (int) $membership->student_id,
            (bool) $data['can_draw'],
        );

        $board = $classroom->boardOrCreate();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => [
                    'student_id' => (int) $student->getKey(),
                    'can_draw' => $allowed,
                    'board' => $board->state($this->rooms->live($classroom)),
                ],
            ]);
        }

        return back()->with('success', $allowed
            ? $student->name.' may now draw on the board until the class ends.'
            : 'Drawing access was removed.');
    }

    /**
     * Creates a classroom for the instructor and redirects to its page with a
     * success flash message.
     *
     * Creates the classroom record in the database, including its join key.
     *
     * @param  StoreClassroomRequest  $request  Validated classroom name and optional course.
     * @return RedirectResponse Redirects to the classroom page with a `success` flash message.
     */
    public function store(StoreClassroomRequest $request): RedirectResponse
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('create', Classroom::class);

        /** @var array{name: string, course_id?: int|null} $data */
        $data = $request->validated();

        $classroom = Classroom::query()->create([
            'instructor_id' => $instructor->getKey(),
            'course_id' => $data['course_id'] ?? null,
            'name' => $data['name'],
            'requires_school_id' => (bool) ($data['requires_school_id'] ?? false),
            'school_id_label' => $data['school_id_label'] ?? null,
        ]);

        return redirect()
            ->route('instructor.classes.show', ['classroom' => $classroom->getKey()])
            ->with('success', 'The class was created. Please share its key with your students.');
    }

    /**
     * Updates one classroom and redirects back with a success flash message.
     *
     * Writes the classroom record in the database.
     *
     * @param  UpdateClassroomRequest  $request  Validated classroom name and optional course.
     * @param  Classroom  $classroom  Classroom to update.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function update(UpdateClassroomRequest $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('update', $classroom);

        /** @var array{name: string, course_id?: int|null, requires_school_id?: bool, school_id_label?: string|null} $data */
        $data = $request->validated();

        $attributes = [
            'name' => $data['name'],
            'course_id' => $data['course_id'] ?? null,
        ];

        if (array_key_exists('requires_school_id', $data)) {
            $attributes['requires_school_id'] = (bool) $data['requires_school_id'];
        }

        if (array_key_exists('school_id_label', $data)) {
            $attributes['school_id_label'] = $data['school_id_label'];
        }

        $classroom->update($attributes);

        return back()->with('success', 'The class was updated.');
    }

    /**
     * Deletes one classroom and redirects to the instructor dashboard with a
     * success flash message.
     *
     * Deletes the classroom record in the database.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom to delete.
     * @return RedirectResponse Redirects to the instructor dashboard route with a `success` flash message.
     */
    public function destroy(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('delete', $classroom);

        $classroom->delete();

        return redirect()
            ->route('instructor.dashboard')
            ->with('success', 'The class was deleted.');
    }

    /**
     * Generates a new join key for one classroom and redirects back with a
     * success flash message.
     *
     * Writes the new join key in the database. The previous key no longer
     * joins the classroom.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom whose join key is replaced.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function rotateKey(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('rotateKey', $classroom);

        $classroom->forceFill(['join_code' => Classroom::generateJoinCode()])->save();

        return back()->with('success', 'A new class key has been generated.');
    }

    /**
     * Returns the payment status to display for one student in a classroom.
     *
     * When a paid course still has an old free enrollment, the status is shown
     * as unpaid. When there is no enrollment, the status depends on whether
     * the course requires payment.
     *
     * @param  Classroom  $classroom  Classroom that owns the course.
     * @param  Enrollment|null  $enrollment  Course enrollment for the student, when one exists.
     */
    private function paymentStatus(Classroom $classroom, ?Enrollment $enrollment): PaymentStatus
    {
        if ($enrollment === null) {
            return $classroom->requiresPayment() ? PaymentStatus::Unpaid : PaymentStatus::Free;
        }

        if ($classroom->requiresPayment() && $enrollment->payment_status === PaymentStatus::Free) {
            return PaymentStatus::Unpaid;
        }

        return $enrollment->payment_status;
    }

    /**
     * Returns a paginated list of one classroom's sessions, newest first.
     *
     * @param  Classroom  $classroom  Classroom whose sessions are listed.
     * @return LengthAwarePaginator<int, array{id: int, title: string|null, description: string|null, state: string, starts_at: string|null, ends_at: string|null, when: string, until: string, materials: list<array{id: int, name: string, pages: int, size: int, url: string}>}>
     */
    private function sessions(Classroom $classroom): LengthAwarePaginator
    {
        return $classroom->callSessions()
            ->with('materials')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(self::LIST_PER_PAGE, ['*'], 'sessions_page')
            ->withQueryString()
            ->through(static fn (CallSession $session): array => [
                'id' => (int) $session->getKey(),
                'title' => $session->title,
                'description' => $session->description,
                'state' => $session->state(),
                'starts_at' => $session->starts_at?->toIso8601String(),
                'ends_at' => $session->ends_at?->toIso8601String(),
                'when' => HumanTime::dayAt($session->starts_at),
                'until' => HumanTime::until($session->starts_at),
                'materials' => $session->materials->map->materialReference()->values()->all(),
            ]);
    }

    /**
     * Returns a paginated roster for the classroom with payment and attendance state.
     *
     * @param  Classroom  $classroom  Classroom whose students are listed.
     * @param  Collection<int, array<string, mixed>>  $attendanceByStudent  Attendance rows keyed by student ID.
     * @param  Collection<int, Enrollment>  $courseEnrollments  Course enrollments keyed by student ID.
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function students(Classroom $classroom, Collection $attendanceByStudent, Collection $courseEnrollments): LengthAwarePaginator
    {
        return $classroom->memberships()
            ->with('student:id,name,email')
            ->join('users', 'users.id', '=', 'classroom_memberships.student_id')
            ->orderBy('users.name')
            ->select('classroom_memberships.*')
            ->paginate(self::LIST_PER_PAGE, ['*'], 'students_page')
            ->withQueryString()
            ->through(function ($membership) use ($classroom, $attendanceByStudent, $courseEnrollments): array {
                $enrollment = $courseEnrollments->get($membership->student_id);
                $status = $this->paymentStatus($classroom, $enrollment);

                return [
                    'id' => (int) $membership->student_id,
                    'name' => (string) $membership->student?->name,
                    'display_name' => $membership->student !== null
                        ? $classroom->displayNameFor($membership->student, $membership->school_id)
                        : (string) $membership->student?->name,
                    'email' => (string) $membership->student?->email,
                    'school_id' => $membership->school_id,
                    'joined_at' => $membership->joined_at?->toDateString(),
                    'attendance_status' => (string) ($attendanceByStudent->get($membership->student_id)['status'] ?? 'Absent'),
                    'payment_status' => $status->value,
                    'payment_label' => $status->label(),
                    'payment_reference' => $enrollment?->payment_reference,
                    'amount_paid_cents' => (int) ($enrollment?->amount_paid_cents ?? 0),
                    'paid_at' => $enrollment?->paid_at?->toDateString(),
                ];
            });
    }

    /**
     * Returns a paginated list of assignments for the classroom.
     *
     * @param  Classroom  $classroom  Classroom whose assignments are listed.
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function assignments(Classroom $classroom): LengthAwarePaginator
    {
        return $classroom->assignments()
            ->withCount([
                'submissions',
                'submissions as graded_count' => fn ($query) => $query->where('status', AssignmentSubmissionStatus::Graded),
            ])
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->paginate(self::LIST_PER_PAGE, ['*'], 'assignments_page')
            ->withQueryString()
            ->through(static fn (Assignment $assignment): array => [
                'id' => (int) $assignment->getKey(),
                'title' => $assignment->title,
                'due_at' => $assignment->due_at?->toIso8601String(),
                'overdue' => $assignment->isOverdue(),
                'max_points' => (int) $assignment->max_points,
                'submissions_count' => (int) $assignment->submissions_count,
                'graded_count' => (int) $assignment->graded_count,
                'file_name' => $assignment->file_name,
                'mime_type' => $assignment->mime_type,
                'preview_kind' => MediaResponse::previewKind($assignment->mime_type, $assignment->file_name),
                'has_file' => $assignment->file_path !== null,
            ]);
    }

    /**
     * Returns the last time each classroom had a call open, keyed by classroom
     * ID.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     * @return Collection<int, object{classroom_id: int, last_seen_at: string}>
     */
    private function roomHistory(array $classroomIds): Collection
    {
        if ($classroomIds === []) {
            return collect();
        }

        return CallSession::query()
            ->whereIn('classroom_id', $classroomIds)
            ->groupBy('classroom_id')
            ->selectRaw('classroom_id, max(last_seen_at) as last_seen_at')
            ->toBase()
            ->get()
            ->keyBy(static fn (object $row): int => (int) $row->classroom_id);
    }

    /**
     * Returns a short label for the last time a classroom had a call open.
     *
     * @param  Classroom  $classroom  Classroom to describe.
     * @param  list<int>  $liveIds  IDs of classrooms that are currently live.
     * @param  Collection<int, object{classroom_id: int, last_seen_at: string}>  $history  Last seen times keyed by classroom ID.
     */
    private function lastSessionLabel(Classroom $classroom, array $liveIds, Collection $history): string
    {
        $row = $history->get((int) $classroom->getKey());

        return HumanTime::lastOpened(
            in_array((int) $classroom->getKey(), $liveIds, true),
            $row === null ? null : (string) $row->last_seen_at,
        );
    }
}
