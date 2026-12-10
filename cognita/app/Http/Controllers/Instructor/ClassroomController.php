<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\AssignmentSubmissionStatus;
use App\Enums\PaymentStatus;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class management: create a class, keep its key, open its live group call.
 */
class ClassroomController extends Controller
{
    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly AttendanceTracker $attendance,
        private readonly BoardSessions $rooms,
        private readonly DrawPermissions $draw,
    ) {}

    /**
     * Every class the instructor owns, with the filters that make a long list
     * usable: a text search, a course and the live/idle state.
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
            'classrooms' => $filtered
                ->map(function (Classroom $classroom) use ($liveIds, $inCall, $history): array {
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
                        'call_url' => route('call.show', ['classroom' => $id]),
                        'class_url' => route('instructor.classes.show', ['classroom' => $id]),
                        'attendance_url' => route('instructor.classes.attendance', ['classroom' => $id]),
                    ];
                })
                ->values()
                ->all(),
        ]);
    }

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

        return Inertia::render('Instructor/Classroom', [
            'classroom' => [
                'id' => (int) $classroom->getKey(),
                'name' => $classroom->name,
                'join_code' => $classroom->join_code,
                'course_id' => $classroom->course_id === null ? null : (int) $classroom->course_id,
                'course' => $classroom->course?->title,
                'requires_payment' => $classroom->requiresPayment(),
                'price_label' => $classroom->requiresPayment() ? $classroom->course?->priceLabel() : null,
                'created_at' => $classroom->created_at?->toDateString(),
                'call_url' => route('call.show', ['classroom' => $classroom->getKey()]),
                'board' => [
                    'surface' => $classroom->board?->surface->value ?? 'canvas',
                    'has_document' => (bool) $classroom->board?->hasDocument(),
                ],
            ],
            'students' => $classroom->memberships
                ->sortBy(fn ($membership): string => (string) $membership->student?->name)
                ->map(function ($membership) use ($classroom, $attendanceByStudent, $courseEnrollments): array {
                    $enrollment = $courseEnrollments->get($membership->student_id);
                    $status = $this->paymentStatus($classroom, $enrollment);

                    return [
                        'id' => (int) $membership->student_id,
                        'name' => (string) $membership->student?->name,
                        'email' => (string) $membership->student?->email,
                        'joined_at' => $membership->joined_at?->toDateString(),
                        'attendance_status' => (string) ($attendanceByStudent->get($membership->student_id)['status'] ?? 'Absent'),
                        'payment_status' => $status->value,
                        'payment_label' => $status->label(),
                        'payment_reference' => $enrollment?->payment_reference,
                        'amount_paid_cents' => (int) ($enrollment?->amount_paid_cents ?? 0),
                        'paid_at' => $enrollment?->paid_at?->toDateString(),
                    ];
                })
                ->values()
                ->all(),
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
            'assignments' => $classroom->assignments()
                ->withCount([
                    'submissions',
                    'submissions as graded_count' => fn ($query) => $query->where('status', AssignmentSubmissionStatus::Graded),
                ])
                ->orderByRaw('due_at is null')
                ->orderBy('due_at')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (Assignment $assignment): array => [
                    'id' => (int) $assignment->getKey(),
                    'title' => $assignment->title,
                    'due_at' => $assignment->due_at?->toIso8601String(),
                    'overdue' => $assignment->isOverdue(),
                    'max_points' => (int) $assignment->max_points,
                    'submissions_count' => (int) $assignment->submissions_count,
                    'graded_count' => (int) $assignment->graded_count,
                    'file_name' => $assignment->file_name,
                    'file_url' => $assignment->file_path === null
                        ? null
                        : route('instructor.assignments.brief', ['assignment' => $assignment->getKey()]),
                    'url' => route('instructor.assignments.show', ['assignment' => $assignment->getKey()]),
                ])
                ->values()
                ->all(),
            'materials' => $classroom->documents()
                ->orderByDesc('created_at')
                ->get()
                ->map(static fn (ClassDocument $document): array => [
                    ...$document->materialReference(),
                    'added' => HumanTime::ago($document->created_at),
                ])
                ->values()
                ->all(),
        ]);
    }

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
            ? $student->name.' may draw until the class ends.'
            : 'Drawing access taken back.');
    }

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
        ]);

        return redirect()
            ->route('instructor.classes.show', ['classroom' => $classroom->getKey()])
            ->with('success', 'Class created. Share its key with your students.');
    }

    public function update(UpdateClassroomRequest $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('update', $classroom);

        /** @var array{name: string, course_id?: int|null} $data */
        $data = $request->validated();

        $classroom->update([
            'name' => $data['name'],
            'course_id' => $data['course_id'] ?? null,
        ]);

        return back()->with('success', 'Class updated.');
    }

    public function destroy(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('delete', $classroom);

        $classroom->delete();

        return redirect()
            ->route('instructor.dashboard')
            ->with('success', 'Class deleted.');
    }

    /** Rotate the join key, for example after it leaked into the wrong group chat. */
    public function rotateKey(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('rotateKey', $classroom);

        $classroom->forceFill(['join_code' => Classroom::generateJoinCode()])->save();

        return back()->with('success', 'A new class key was generated.');
    }

    /** A free course can still have old `free` rows; show them as unpaid once paid. */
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
     * The sessions of one class, newest first.
     *
     * The instructor sees the whole list: what is scheduled, what is running and
     * what is already behind them.
     *
     * @return list<array{id: int, title: string|null, description: string|null, state: string, starts_at: string|null, ends_at: string|null, when: string, until: string, materials: list<array{id: int, name: string, pages: int, size: int, url: string}>}>
     */
    private function sessions(Classroom $classroom): array
    {
        return $this->rooms->history($classroom)
            ->map(static fn (CallSession $session): array => [
                'id' => (int) $session->getKey(),
                'title' => $session->title,
                'description' => $session->description,
                'state' => $session->state(),
                'starts_at' => $session->starts_at?->toIso8601String(),
                'ends_at' => $session->ends_at?->toIso8601String(),
                'when' => HumanTime::dayAt($session->starts_at),
                'until' => HumanTime::until($session->starts_at),
                'materials' => $session->materials->map->materialReference()->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The last time each class had a room open.
     *
     * @param  list<int>  $classroomIds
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
     * @param  list<int>  $liveIds
     * @param  Collection<int, object{classroom_id: int, last_seen_at: string}>  $history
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
