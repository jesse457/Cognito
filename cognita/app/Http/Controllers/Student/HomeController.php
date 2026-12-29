<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\LessonProgressStatus;
use App\Http\Controllers\Concerns\PaginatesCollections;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\LessonProgress;
use App\Models\User;
use App\Services\AttendanceTracker;
use App\Services\BoardSessions;
use App\Services\ClassroomAccess;
use App\Services\CoursePayments;
use App\Services\LearningOverview;
use App\Support\HumanTime;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows the student home page with joined classrooms, live sessions,
 * attendance totals, and recent sessions. Attendance shown here is
 * recorded automatically during calls.
 */
class HomeController extends Controller
{
    use PaginatesCollections;
    /** How far back the "recent attendance" history and session count look. */
    private const HISTORY_DAYS = 30;

    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly BoardSessions $rooms,
        private readonly CoursePayments $payments,
        private readonly LearningOverview $learning,
    ) {}

    /**
     * Shows the student home page with learning overview, account summary,
     * joined classrooms, live state, and recent sessions.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @return Response Inertia response rendering `Student/Home` with payload keys `learning`, `overview`, `stats`, `courses`, `classrooms`, and `recent`. `stats` contains classes, courses, live, in_call, time_in_class, and sessions.
     */
    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $this->authorize('viewAny', Classroom::class);

        $this->authorize('viewStudentDashboard', User::class);

        $classrooms = $this->access->forStudent($student);
        $classroomIds = $classrooms->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $liveIds = $this->rooms->liveAmong($classroomIds);
        $history = $this->history($student, $classroomIds);
        $lastAttended = $this->lastAttended($student, $classroomIds);
        $nextSessions = $this->rooms->nextScheduledAmong($classroomIds);
        $learning = $this->learning->forStudent($student);
        $learning['courses'] = $this->paginateCollection(collect($learning['courses']), $request, 5, 'courses_page');

        return Inertia::render('Student/Home', [
            'learning' => $learning,
            'overview' => $this->overview($student),
            'stats' => [
                'classes' => $classrooms->count(),
                'courses' => $classrooms->whereNotNull('course_id')->unique('course_id')->count(),
                'live' => count($liveIds),
                'in_call' => $history->filter(fn (AttendanceRecord $record): bool => $this->isPresent($record))->count(),
                'time_in_class' => HumanTime::duration($this->secondsSince($history, 7)),
                'sessions' => $history->count(),
            ],

            'courses' => $this->courses($classrooms, $liveIds),
            'classrooms' => $classrooms
                ->map(fn (Classroom $classroom): array => [
                    'id' => (int) $classroom->getKey(),
                    'name' => $classroom->name,
                    'join_code' => $classroom->join_code,
                    'course' => $classroom->course?->title,
                    'instructor' => $classroom->instructor?->name,
                    'members' => (int) $classroom->memberships_count,
                    'live' => in_array((int) $classroom->getKey(), $liveIds, true),
                    'last_attended' => $this->lastAttendedLabel($lastAttended[(int) $classroom->getKey()] ?? null),
                    'next_session' => $this->nextSession($nextSessions->get((int) $classroom->getKey())),
                    'payment' => $this->payments->stateForClassroom($classroom, $student),
                ])
                ->values()
                ->all(),
            'recent' => $this->recent($history),
        ]);
    }

    /**
     * Returns an account summary for the student, including completed lessons
     * and all-time session counts.
     *
     * @param  User  $student  Student to summarize.
     * @return array<string, mixed>
     */
    private function overview(User $student): array
    {
        return [
            'name' => $student->name,
            'email' => $student->email,
            'initials' => $student->initials(),
            'role_label' => $student->role?->label() ?? 'Student',
            'status_label' => $student->status?->label() ?? 'Active',
            'member_since' => $student->created_at?->toFormattedDateString() ?? '—',
            'lessons_completed' => (int) LessonProgress::query()
                ->where('user_id', $student->getKey())
                ->where('status', LessonProgressStatus::Completed->value)
                ->count(),
            'sessions_all_time' => (int) AttendanceRecord::query()
                ->where('user_id', $student->getKey())
                ->count(),
            'total_members_platform' => (int) User::query()->count(),
        ];
    }

    /**
     * Formats the next session a student may enter for a classroom, when one
     * is announced.
     *
     * @param  CallSession|null  $session  Next announced session for the classroom.
     * @return array{when: string, until: string, title: string|null, description: string|null, state: string, materials: list<array{id: int, name: string, pages: int, size: int, url: string}>}|null
     */
    private function nextSession(?CallSession $session): ?array
    {
        if ($session === null) {
            return null;
        }

        return [
            'when' => HumanTime::dayAt($session->starts_at),
            'until' => HumanTime::until($session->starts_at),
            'title' => $session->title,
            'description' => $session->description,
            'state' => $session->state(),
            'materials' => $session->materials->map->materialReference()->values()->all(),
        ];
    }

    /**
     * Returns the student's attendance records for the recent history window,
     * newest first.
     *
     * @param  User  $student  Student whose records are loaded.
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     * @return Collection<int, AttendanceRecord>
     */
    private function history(User $student, array $classroomIds): Collection
    {
        if ($classroomIds === []) {
            return collect();
        }

        return AttendanceRecord::query()
            ->where('user_id', $student->getKey())
            ->whereIn('classroom_id', $classroomIds)
            ->where('attended_on', '>=', now()->subDays(self::HISTORY_DAYS - 1)->toDateString())
            ->with('classroom:id,name')
            ->orderByDesc('joined_at')
            ->get();
    }

    /**
     * Returns the most recent attended day for each classroom, for all time.
     * Keys are classroom IDs and values are Y-m-d dates.
     *
     * @param  User  $student  Student whose records are checked.
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     * @return array<int, string>
     */
    private function lastAttended(User $student, array $classroomIds): array
    {
        if ($classroomIds === []) {
            return [];
        }

        return AttendanceRecord::query()
            ->where('user_id', $student->getKey())
            ->whereIn('classroom_id', $classroomIds)
            ->groupBy('classroom_id')
            ->selectRaw('classroom_id, max(attended_on) as last_on')
            ->toBase()
            ->get()
            ->mapWithKeys(static fn (object $row): array => [
                (int) $row->classroom_id => (string) $row->last_on,
            ])
            ->all();
    }

    /**
     * Returns whether an attendance record is currently in a call. The record
     * must be open and heartbeated recently.
     *
     * @param  AttendanceRecord  $record  Attendance record to check.
     */
    private function isPresent(AttendanceRecord $record): bool
    {
        $window = now()->subSeconds(AttendanceTracker::PRESENT_WINDOW_SECONDS);

        return $record->left_at === null
            && $record->last_seen_at !== null
            && $record->last_seen_at->getTimestamp() >= $window->getTimestamp();
    }

    /**
     * Returns the total attended seconds within the last number of days of the
     * history window.
     *
     * @param  Collection<int, AttendanceRecord>  $history  Attendance records to total.
     * @param  int  $days  Number of days to include.
     */
    private function secondsSince(Collection $history, int $days): int
    {
        $from = now()->subDays($days - 1)->startOfDay();

        return (int) $history
            ->filter(static fn (AttendanceRecord $record): bool => $record->attended_on->greaterThanOrEqualTo($from))
            ->sum(static fn (AttendanceRecord $record): int => $record->seconds());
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

    /**
     * Groups the student classrooms by course and returns course totals with
     * live state.
     *
     * @param  Collection<int, Classroom>  $classrooms  Classrooms joined by the student.
     * @param  list<int>  $liveIds  IDs of classrooms that are currently live.
     * @return list<array{id: int, title: string, classes: int, members: int, live: bool}>
     */
    private function courses(Collection $classrooms, array $liveIds): array
    {
        return $classrooms
            ->filter(static fn (Classroom $classroom): bool => $classroom->course !== null)
            ->groupBy(static fn (Classroom $classroom): int => (int) $classroom->course_id)
            ->map(static fn (Collection $group, int $courseId): array => [
                'id' => $courseId,
                'title' => (string) $group->first()->course?->title,
                'classes' => $group->count(),
                'members' => (int) $group->sum('memberships_count'),
                'live' => $group->contains(
                    static fn (Classroom $classroom): bool => in_array((int) $classroom->getKey(), $liveIds, true),
                ),
            ])
            ->sortBy('title')
            ->values()
            ->all();
    }

    /**
     * Returns the five most recent attended sessions for display on the
     * student home page.
     *
     * @param  Collection<int, AttendanceRecord>  $history  Recent attendance records, newest first.
     * @return list<array{id: int, classroom: string, classroom_id: int, when: string, duration: string, live: bool}>
     */
    private function recent(Collection $history): array
    {
        $window = now()->subSeconds(AttendanceTracker::PRESENT_WINDOW_SECONDS);

        return $history
            ->take(5)
            ->map(static fn (AttendanceRecord $record): array => [
                'id' => (int) $record->getKey(),
                'classroom' => (string) $record->classroom?->name,
                'classroom_id' => (int) $record->classroom_id,
                'when' => HumanTime::dayAt($record->joined_at),
                'duration' => HumanTime::duration($record->seconds()),
                'live' => $record->left_at === null
                    && $record->last_seen_at !== null
                    && $record->last_seen_at->getTimestamp() >= $window->getTimestamp(),
            ])
            ->values()
            ->all();
    }
}
