<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Concerns\PaginatesCollections;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\CallSession;
use App\Models\ClassDocument;
use App\Models\Classroom;
use App\Models\User;
use App\Services\BoardSessions;
use App\Services\ClassroomAccess;
use App\Services\CoursePayments;
use App\Support\HumanTime;
use App\Support\MediaResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows the classrooms a student joined with a class key. The index lists
 * all joined classrooms. The show page displays one classroom with the
 * student attendance, assignments, sessions, and materials.
 */
class ClassroomController extends Controller
{
    use PaginatesCollections;

    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly BoardSessions $rooms,
        private readonly CoursePayments $payments,
    ) {}

    /**
     * Lists the classrooms the signed-in student joined, with optional search,
     * course, and live filters.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with optional `q`, `course`, and `live` query values.
     * @return Response Inertia response rendering `Student/Classrooms` with payload keys `filters`, `stats`, `courses`, and `classrooms`. `stats` contains classes, courses, live, and materials; `classrooms` is a paginator.
     */
    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('viewAny', Classroom::class);
        $key = trim((string) $request->query('q', ''));

        $classrooms = $this->access->forStudent($student, $key);
        $ids = $this->ids($classrooms);
        $liveIds = $this->rooms->liveAmong($ids);
        $summaries = $this->attendanceSummaries($student, $ids);
        $documents = $this->documentCounts($ids);

        $term = mb_strtolower(trim((string) $request->query('q', '')));
        $courseId = $request->integer('course') ?: null;
        $liveOnly = $request->boolean('live');

        $filtered = $classrooms->filter(function (Classroom $classroom) use ($term, $courseId, $liveOnly, $liveIds): bool {
            $live = in_array((int) $classroom->getKey(), $liveIds, true);

            if ($courseId !== null && (int) $classroom->course_id !== $courseId) {
                return false;
            }

            if ($liveOnly && ! $live) {
                return false;
            }

            if ($term === '') {
                return true;
            }

            $haystack = mb_strtolower(implode(' ', array_filter([
                $classroom->name,
                $classroom->join_code,
                $classroom->course?->title,
                $classroom->instructor?->name,
            ])));

            return str_contains($haystack, $term);
        });

        $courses = $classrooms
            ->filter(static fn (Classroom $classroom): bool => $classroom->course !== null)
            ->groupBy(static fn (Classroom $classroom): int => (int) $classroom->course_id)
            ->map(static fn (Collection $group, int $id): array => [
                'id' => $id,
                'title' => (string) $group->first()->course?->title,
                'classes' => $group->count(),
            ])
            ->sortBy('title')
            ->values()
            ->all();

        return Inertia::render('Student/Classrooms', [
            'filters' => [
                'q' => (string) $request->query('q', ''),
                'course' => $courseId,
                'live' => $liveOnly,
            ],
            'stats' => [
                'classes' => $classrooms->count(),
                'courses' => count($courses),
                'live' => count($liveIds),
                'materials' => array_sum($documents),
            ],
            'courses' => $courses,
            'classrooms' => $this->paginateCollection($filtered, $request)
                ->through(function (Classroom $classroom) use ($liveIds, $summaries, $documents, $student): array {
                    $id = (int) $classroom->getKey();
                    $summary = $summaries[$id] ?? $this->emptySummary();

                    return [
                        'id' => $id,
                        'name' => $classroom->name,
                        'join_code' => $classroom->join_code,
                        'course' => $classroom->course?->title,
                        'is_member' => $classroom->memberships->isNotEmpty(),
                        'instructor' => $classroom->instructor?->name,
                        'members' => (int) $classroom->memberships_count,
                        'live' => in_array($id, $liveIds, true),
                        'last_attended' => $this->lastAttendedLabel($summary['last_on']),
                        'sessions' => $summary['sessions'],
                        'time_in_class' => HumanTime::duration($summary['seconds']),
                        'days' => $summary['days'],
                        'materials' => (int) ($documents[$id] ?? 0),
                        'payment' => $this->payments->stateForClassroom($classroom, $student),
                    ];
                }),
        ]);
    }

    /**
     * Shows one joined classroom with the student's attendance summary, recent
     * sessions, assignments, materials, payment state, and session list.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom to show.
     * @return Response Inertia response rendering `Student/Classroom` with payload keys `assignments`, `classroom`, `summary`, `recent`, `materials`, `payment`, `session_state`, and `sessions`.
     */
    public function show(Request $request, Classroom $classroom): Response
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('view', $classroom);

        $classroom->load(['course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions', 'instructor:id,name']);
        $classroom->loadCount('memberships');

        $records = AttendanceRecord::query()
            ->where('classroom_id', $classroom->getKey())
            ->where('user_id', $student->getKey())
            ->orderByDesc('joined_at')
            ->get();

        $summary = [
            'sessions' => $records->count(),
            'seconds' => (int) $records->sum(static fn (AttendanceRecord $record): int => $record->seconds()),
            'days' => $records->pluck('attended_on')->map(static fn ($day): string => $day->toDateString())->unique()->count(),
            'last_on' => $records->first()?->attended_on?->toDateString(),
        ];

        $documents = $classroom->documents()
            ->latest()
            ->get()
            ->map(static fn (ClassDocument $document): array => [
                'id' => (int) $document->getKey(),
                'name' => $document->name,
                'pages' => (int) $document->pages,
                'size' => (int) $document->size,
                'added' => HumanTime::ago($document->created_at),
            ])
            ->values();

        $session = $this->rooms->live($classroom);
        $live = $session !== null;
        $sessionState = $this->rooms->stateGiven(
            $classroom,
            $session,
            $session === null ? $this->rooms->nextScheduled($classroom) : null,
        );

        $assignments = Assignment::query()
            ->visibleToStudent($student)
            ->where(function ($query) use ($classroom): void {
                $query->where('classroom_id', $classroom->getKey());

                if ($classroom->course_id !== null) {
                    $query->orWhere(fn ($inner) => $inner
                        ->whereNull('classroom_id')
                        ->where('course_id', $classroom->course_id));
                }
            })
            ->with([
                'classroom:id,name',
                'course:id,title',
                'submissionFor' => fn ($query) => $query->where('student_id', $student->getKey()),
            ])
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Assignment $assignment): array => [
                'id' => (int) $assignment->getKey(),
                'title' => $assignment->title,
                'description' => $assignment->description,
                'classroom' => $assignment->classroom?->name,
                'file_name' => $assignment?->file_name,
                'mime_type' => $assignment->mime_type,
                'preview_kind' => MediaResponse::previewKind($assignment->mime_type, $assignment->file_name),
                'course' => $assignment->course?->title,
                'due_at' => $assignment->due_at?->toIso8601String(),
                'overdue' => $assignment->isOverdue(),
                'status' => $assignment->submissionFor?->status?->value,
                'grade' => $assignment->submissionFor?->grade,
                'max_points' => (int) $assignment->max_points,
            ])
            ->values();

        return Inertia::render('Student/Classroom', [
            'assignments' => $this->paginateCollection($assignments, $request, 5, 'assignments_page'),
            'classroom' => [
                'id' => (int) $classroom->getKey(),
                'name' => $classroom->name,
                'join_code' => $classroom->join_code,
                'course' => $classroom->course?->title,
                'instructor' => $classroom->instructor?->name,
                'members' => (int) $classroom->memberships_count,
                'live' => $live,
                'class_days' => (int) AttendanceRecord::query()
                    ->where('classroom_id', $classroom->getKey())
                    ->distinct()
                    ->count('attended_on'),
            ],
            'summary' => [
                ...$summary,
                'time_in_class' => HumanTime::duration($summary['seconds']),
                'last_attended' => $this->lastAttendedLabel($summary['last_on']),
            ],
            'recent' => $this->paginateCollection(
                $records->map(static fn (AttendanceRecord $record): array => [
                    'id' => (int) $record->getKey(),
                    'when' => HumanTime::dayAt($record->joined_at),
                    'duration' => HumanTime::duration($record->seconds()),
                    'live' => $record->left_at === null
                        && $record->last_seen_at !== null
                        && $record->last_seen_at->getTimestamp() >= now()->subSeconds(180)->getTimestamp(),
                ]),
                $request,
                5,
                'recent_page',
            ),
            'materials' => $this->paginateCollection($documents, $request, 5, 'materials_page'),
            'payment' => $this->payments->stateForClassroom($classroom, $student),
            'session_state' => $sessionState,
            'sessions' => $this->paginateCollection(collect($this->sessions($classroom)), $request, 5, 'sessions_page'),
        ]);
    }

    /**
     * Lists the sessions of one classroom for a student. Past sessions are
     * included with their state and cannot be joined again.
     *
     * @param  Classroom  $classroom  Classroom whose sessions are listed.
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
     * Returns per-classroom attendance totals for one student, keyed by
     * classroom ID.
     *
     * @param  User  $student  Student whose attendance is totaled.
     * @param  list<int>  $ids  Classroom IDs to include.
     * @return array<int, array{sessions: int, seconds: int, days: int, last_on: string|null}>
     */
    private function attendanceSummaries(User $student, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // One grouped query is used instead of loading attendance rows into PHP.
        // Rows without a call session calculate duration from timestamps. This
        // matches AttendanceRecord::seconds().
        $elapsed = AttendanceRecord::elapsedSecondsSql('joined_at', 'coalesce(left_at, last_seen_at)');

        return AttendanceRecord::query()
            ->where('user_id', $student->getKey())
            ->whereIn('classroom_id', $ids)
            ->groupBy('classroom_id')
            ->selectRaw('classroom_id, count(*) as sessions, count(distinct attended_on) as days, max(attended_on) as last_on')
            ->selectRaw("sum(case when call_session_id is null then {$elapsed} else present_seconds end) as seconds")
            ->toBase()
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->classroom_id => [
                'sessions' => (int) $row->sessions,
                'seconds' => max(0, (int) round((float) $row->seconds)),
                'days' => (int) $row->days,
                'last_on' => $row->last_on === null ? null : substr((string) $row->last_on, 0, 10),
            ]])
            ->all();
    }

    /**
     * Returns how many PDF documents each classroom holds, keyed by classroom
     * ID.
     *
     * @param  list<int>  $ids  Classroom IDs to include.
     * @return array<int, int>
     */
    private function documentCounts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return ClassDocument::query()
            ->whereIn('classroom_id', $ids)
            ->groupBy('classroom_id')
            ->selectRaw('classroom_id, count(*) as total')
            ->toBase()
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->classroom_id => (int) $row->total])
            ->all();
    }

    /**
     * Returns the IDs of a classroom collection as a list of integers.
     *
     * @param  Collection<int, Classroom>  $classrooms  Classrooms to collect IDs from.
     * @return list<int>
     */
    private function ids(Collection $classrooms): array
    {
        return $classrooms->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    /**
     * Returns an attendance summary with zero totals for a classroom with no
     * records.
     *
     * @return array{sessions: int, seconds: int, days: int, last_on: string|null}
     */
    private function emptySummary(): array
    {
        return ['sessions' => 0, 'seconds' => 0, 'days' => 0, 'last_on' => null];
    }

    /**
     * Returns a short label for the last attended date.
     *
     * @param  string|null  $date  Last attended date in Y-m-d format, when known.
     */
    private function lastAttendedLabel(?string $date): string
    {
        return HumanTime::lastAttended($date);
    }
}
