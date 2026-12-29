<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\AssignmentSubmissionStatus;
use App\Http\Controllers\Concerns\PaginatesCollections;
use App\Http\Controllers\Controller;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\User;
use App\Services\AttendanceTracker;
use App\Services\BoardSessions;
use App\Services\ClassroomAccess;
use App\Services\LearningOverview;
use App\Support\HumanTime;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows the instructor dashboard, including live classes, courses,
 * classrooms, statistics, and recent activity.
 */
class DashboardController extends Controller
{
    use PaginatesCollections;
    /**
     * Shows the instructor dashboard with live classes, course and classroom
     * lists, statistics, and recent activity.
     *
     * No database records are written.
     *
     * @param  ClassroomAccess  $access  Service that returns the instructor classrooms.
     * @param  BoardSessions  $rooms  Service that reports live and upcoming sessions.
     * @param  AttendanceTracker  $attendance  Service that counts students currently in calls.
     * @param  LearningOverview  $learning  Service that returns learning overview data.
     * @return Response Inertia response rendering `Instructor/Dashboard` with payload keys `learning`, `stats`, `courses`, `classrooms`, and `activity`.
     */
    public function __invoke(
        ClassroomAccess $access,
        BoardSessions $rooms,
        AttendanceTracker $attendance,
        LearningOverview $learning,
    ): Response {
        $this->authorize('viewInstructorDashboard', User::class);

        /** @var User $instructor */
        $instructor = request()->user();

        $classrooms = $access->forInstructor($instructor);
        $classroomIds = $classrooms->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $liveIds = $rooms->liveAmong($classroomIds);
        $inCall = $attendance->presentNowByClassroom($classroomIds);
        $history = $this->roomHistory($classroomIds);
        $nextSessions = $rooms->nextScheduledAmong($classroomIds);

        $request = request();
        $learningData = $learning->forInstructor($instructor);
        $learningData['courses'] = $this->paginateCollection(collect($learningData['courses']), $request, 5, 'learning_courses_page');

        $courses = $instructor->courses()
            ->withCount('classrooms')
            ->orderByDesc('id')
            ->get();

        $courseOptions = $courses
            ->map(fn ($course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'description' => $course->description,
                'classrooms_count' => (int) $course->classrooms_count,
                'is_paid' => $course->requiresPayment(),
                'price_cents' => (int) $course->price_cents,
                'currency' => $course->currency,
                'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                'payment_url' => $course->payment_url,
                'payment_instructions' => $course->payment_instructions,
                'students' => (int) $classrooms
                    ->where('course_id', (int) $course->getKey())
                    ->sum('memberships_count'),
            ])
            ->values();

        return Inertia::render('Instructor/Dashboard', [
            'learning' => $learningData,
            'stats' => [
                'live_classes' => count($liveIds),
                'in_call' => array_sum($inCall),
                'classes' => $classrooms->count(),
                'students' => (int) $classrooms->sum('memberships_count'),
                'unassigned' => $classrooms->whereNull('course_id')->count(),
                'rooms_this_week' => $this->roomsThisWeek($classroomIds),
                'minutes_taught_this_week' => $this->minutesTaughtThisWeek($classroomIds),
                'new_students_this_week' => $this->newStudentsThisWeek($classroomIds),
                'assignments_to_grade' => $this->assignmentsToGrade($classroomIds),
            ],
            'courses' => $this->paginateCollection($courseOptions, $request, 5, 'courses_page'),
            'course_options' => $courseOptions->all(),
            'classrooms' => $classrooms
                ->map(fn (Classroom $classroom): array => [
                    'id' => (int) $classroom->getKey(),
                    'name' => $classroom->name,
                    'join_code' => $classroom->join_code,
                    'course' => $classroom->course?->title,
                    'members' => (int) $classroom->memberships_count,
                    'live' => in_array((int) $classroom->getKey(), $liveIds, true),
                    'in_call' => (int) ($inCall[(int) $classroom->getKey()] ?? 0),
                    'last_session' => $this->lastSessionLabel($classroom, $liveIds, $history),
                    'next_session' => $this->nextSession($nextSessions->get((int) $classroom->getKey())),
                ])
                ->values()
                ->all(),
            'activity' => $this->activity($classroomIds),
        ]);
    }

    /**
     * Formats the next announced session for one classroom, when one exists.
     *
     * @param  CallSession|null  $session  Next announced session for the classroom.
     * @return array{when: string, until: string, state: string, materials: list<array{id: int, name: string, pages: int, size: int, url: string}>}|null
     */
    private function nextSession(?CallSession $session): ?array
    {
        if ($session === null) {
            return null;
        }

        return [
            'when' => HumanTime::dayAt($session->starts_at),
            'until' => HumanTime::until($session->starts_at),
            'state' => $session->state(),
            'materials' => $session->materials->map->materialReference()->values()->all(),
        ];
    }

    /**
     * Returns the last time each classroom had a call open and how many rooms
     * it has held, keyed by classroom ID. Uses one grouped query for all
     * classrooms.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     * @return Collection<int, object{classroom_id: int, last_seen_at: string, rooms: int}>
     */
    private function roomHistory(array $classroomIds): Collection
    {
        if ($classroomIds === []) {
            return collect();
        }

        return CallSession::query()
            ->whereIn('classroom_id', $classroomIds)
            ->groupBy('classroom_id')
            ->selectRaw('classroom_id, max(last_seen_at) as last_seen_at, count(*) as rooms')
            ->toBase()
            ->get()
            ->keyBy(static fn (object $row): int => (int) $row->classroom_id);
    }

    /**
     * Returns how many call rooms were created for these classrooms in the
     * last seven days.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     */
    private function roomsThisWeek(array $classroomIds): int
    {
        if ($classroomIds === []) {
            return 0;
        }

        return CallSession::query()
            ->whereIn('classroom_id', $classroomIds)
            ->where('created_at', '>=', now()->subDays(7))
            ->count();
    }

    /**
     * Returns the total minutes students spent in these classrooms in the last
     * seven days, summed from attendance records.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     */
    private function minutesTaughtThisWeek(array $classroomIds): int
    {
        if ($classroomIds === []) {
            return 0;
        }

        $elapsed = AttendanceRecord::elapsedSecondsSql('joined_at', 'left_at');

        $row = AttendanceRecord::query()
            ->whereIn('classroom_id', $classroomIds)
            ->whereNotNull('left_at')
            ->where('attended_on', '>=', now()->subDays(6)->toDateString())
            ->selectRaw("coalesce(sum({$elapsed}), 0) as total_seconds")
            ->first();

        return (int) round(((float) ($row->total_seconds ?? 0)) / 60);
    }

    /**
     * Returns how many students joined any of these classrooms in the last
     * seven days.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     */
    private function newStudentsThisWeek(array $classroomIds): int
    {
        if ($classroomIds === []) {
            return 0;
        }

        return ClassroomMembership::query()
            ->whereIn('classroom_id', $classroomIds)
            ->where('joined_at', '>=', now()->subDays(7))
            ->count();
    }

    /**
     * Returns how many submitted assignment answers in these classrooms have
     * not been graded yet.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     */
    private function assignmentsToGrade(array $classroomIds): int
    {
        if ($classroomIds === []) {
            return 0;
        }

        return AssignmentSubmission::query()
            ->where('status', AssignmentSubmissionStatus::Submitted->value)
            ->whereHas('assignment', fn ($query) => $query->whereIn('classroom_id', $classroomIds))
            ->count();
    }

    /**
     * Returns a short label for the last time a classroom had a call open.
     *
     * @param  Classroom  $classroom  Classroom to describe.
     * @param  list<int>  $liveIds  IDs of classrooms that are currently live.
     * @param  Collection<int, object{classroom_id: int, last_seen_at: string, rooms: int}>  $history  Room history keyed by classroom ID.
     */
    private function lastSessionLabel(Classroom $classroom, array $liveIds, Collection $history): string
    {
        $row = $history->get((int) $classroom->getKey());

        return HumanTime::lastOpened(
            in_array((int) $classroom->getKey(), $liveIds, true),
            $row === null ? null : (string) $row->last_seen_at,
        );
    }

    /**
     * Returns a short activity feed for these classrooms, combining students
     * who joined a call and students who joined a classroom with a key.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     * @return list<array{id: string, kind: string, title: string, meta: string, at: string, href: string}>
     */
    private function activity(array $classroomIds): array
    {
        if ($classroomIds === []) {
            return [];
        }

        $joinedCalls = AttendanceRecord::query()
            ->whereIn('classroom_id', $classroomIds)
            ->with(['student:id,name', 'classroom:id,name'])
            ->latest('joined_at')
            ->limit(6)
            ->get()
            ->map(fn (AttendanceRecord $record): array => [
                'id' => 'call-'.$record->getKey(),
                'kind' => 'call',
                'title' => ($record->student?->name ?? 'A student').' joined a call',
                'meta' => (string) $record->classroom?->name,
                'at' => HumanTime::ago($record->joined_at),
                'classroom_id' => (int) $record->classroom_id,
                'date' => $record->attended_on?->toDateString(),
                'weight' => $record->joined_at->getTimestamp(),
            ]);

        $joinedClasses = ClassroomMembership::query()
            ->whereIn('classroom_id', $classroomIds)
            ->with(['student:id,name', 'classroom:id,name'])
            ->latest('joined_at')
            ->limit(4)
            ->get()
            ->map(fn (ClassroomMembership $membership): array => [
                'id' => 'membership-'.$membership->getKey(),
                'kind' => 'enrolment',
                'title' => ($membership->student?->name ?? 'A student').' joined the class with a class key',
                'meta' => (string) $membership->classroom?->name,
                'at' => HumanTime::ago($membership->joined_at),
                'classroom_id' => (int) $membership->classroom_id,
                'date' => null,
                'weight' => $membership->joined_at->getTimestamp(),
            ]);

        return $joinedCalls
            ->concat($joinedClasses)
            ->sortByDesc('weight')
            ->take(6)
            ->map(static fn (array $item): array => Arr::except($item, ['weight']))
            ->values()
            ->all();
    }
}
