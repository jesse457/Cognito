<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\LessonProgressStatus;
use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\AttendanceRecord;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\LessonProgress;
use App\Models\Question;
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
 * The student home: a dashboard of the classes this student joined with a key.
 *
 * The key form stays at the top of the page because it is the one thing a
 * student arrives to do. Everything below it is orientation: which class is
 * live *right now*, how much time they have spent in class, when they were last
 * in a call, and the one-click way into each room.
 *
 * Attendance is automatic and read-only here — the same rows the instructor's
 * register shows, seen from the student's side.
 */
class HomeController extends Controller
{
    /** How far back the "recent attendance" history and session count look. */
    private const HISTORY_DAYS = 30;

    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly BoardSessions $rooms,
        private readonly CoursePayments $payments,
        private readonly LearningOverview $learning,
    ) {}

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

        return Inertia::render('Student/Home', [
            'learning' => $this->learning->forStudent($student),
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
                    'call_url' => route('call.show', ['classroom' => $classroom->getKey()]),
                ])
                ->values()
                ->all(),
            'recent' => $this->recent($history),
        ]);
    }

    /**
     * A whole-account summary: who the student is and everything they have
     * built up across classes and the community, not just this week's classes.
     *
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
            'posts' => (int) Question::query()->where('created_at', '>=', now()->subDays(30))->where('user_id', $student->getKey())->count(),
            'answers' => (int) Answer::query()->where('created_at', '>=', now()->subDays(30))->where('user_id', $student->getKey())->count(),
            'groups' => (int) $student->joinedGroups()->count(),
            'lessons_completed' => (int) LessonProgress::query()
                ->where('user_id', $student->getKey())
                ->where('status', LessonProgressStatus::Completed->value)
                ->count(),
            'sessions_all_time' => (int) AttendanceRecord::query()
                ->where('user_id', $student->getKey())
                ->where('created_at', '>=', now()->subDays(30))
                ->count(),
            'total_posts_platform' => (int) Question::query()->where('created_at', '>=', now()->subDays(30))->count(),
            'total_members_platform' => (int) User::query()->where('created_at', '>=', now()->subDays(30))->count(),
        ];
    }

    /**
     * The next session a student may enter for this class.
     *
     * A student can only enter a session the instructor announced, so this is
     * the one they are waiting for.
     *
     * @return array{
     *     when: string,
     *     until: string,
     *     title: string|null,
     *     description: string|null,
     *     state: string,
     *     materials: list<array{id: int, name: string, pages: int, size: int, url: string}>
     * }|null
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
     * The student's own attendance rows for the recent past, newest first.
     *
     * @param  list<int>  $classroomIds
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
     * The most recent day each class was attended, for the "last in class" line
     * on every class card. All-time, not just the history window.
     *
     * @param  list<int>  $classroomIds
     * @return array<int, string> classroom id => Y-m-d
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

    /** Whether this record is in a call right now (open, heartbeated recently). */
    private function isPresent(AttendanceRecord $record): bool
    {
        $window = now()->subSeconds(AttendanceTracker::PRESENT_WINDOW_SECONDS);

        return $record->left_at === null
            && $record->last_seen_at !== null
            && $record->last_seen_at->getTimestamp() >= $window->getTimestamp();
    }

    /** Total seconds attended inside the last N days of the history window. */
    private function secondsSince(Collection $history, int $days): int
    {
        $from = now()->subDays($days - 1)->startOfDay();

        return (int) $history
            ->filter(static fn (AttendanceRecord $record): bool => $record->attended_on->greaterThanOrEqualTo($from))
            ->sum(static fn (AttendanceRecord $record): int => $record->seconds());
    }

    private function lastAttendedLabel(?string $date): string
    {
        return HumanTime::lastAttended($date);
    }

    /**
     * The courses this student is enrolled in through their classes.
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @param  list<int>  $liveIds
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
     * The handful of latest call sessions, as the student experienced them.
     *
     * @param  Collection<int, AttendanceRecord>  $history
     * @return list<array{id: int, classroom: string, classroom_id: int, when: string, duration: string, live: bool, href: string}>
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
                'href' => route('call.show', ['classroom' => $record->classroom_id]),
            ])
            ->values()
            ->all();
    }
}
