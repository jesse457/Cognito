<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Concerns\PaginatesCollections;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use App\Services\AttendanceTracker;
use App\Services\BoardSessions;
use App\Services\ClassroomAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows attendance for all of an instructor's classes and for one classroom
 * on one day. Attendance records are created automatically during calls.
 * This controller only reads them.
 */
class AttendanceController extends Controller
{
    use PaginatesCollections;

    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly AttendanceTracker $attendance,
    ) {}

    /**
     * Shows attendance totals for every classroom owned by the instructor on
     * one day, plus a seven day trend.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with an optional `date` query value.
     * @param  BoardSessions  $rooms  Service that reports which classrooms are live.
     * @return Response Inertia response rendering `Instructor/AttendanceOverview` with payload keys `filters`, `stats`, and `report`. `stats` contains classes, students, present, absent, and rate. `report` contains date, date_label, today, rows, and trend; `rows` is a paginator.
     */
    public function index(Request $request, BoardSessions $rooms): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('viewAny', Classroom::class);

        $classrooms = $this->access->forInstructor($instructor);
        $ids = $classrooms->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $date = $this->attendance->date($request->query('date'));
        $liveIds = $rooms->liveAmong($ids);

        $records = AttendanceRecord::query()
            ->whereIn('classroom_id', $ids)
            ->whereDate('attended_on', $date)
            ->get()
            ->groupBy(static fn (AttendanceRecord $record): int => (int) $record->classroom_id);

        $rows = $classrooms
            ->map(function (Classroom $classroom) use ($records, $liveIds, $date): array {
                $id = (int) $classroom->getKey();
                $present = $records->get($id, collect())->pluck('user_id')->unique()->count();
                $members = (int) $classroom->memberships_count;
                $absent = max(0, $members - $present);

                return [
                    'id' => $id,
                    'name' => $classroom->name,
                    'course' => $classroom->course?->title,
                    'members' => $members,
                    'present' => $present,
                    'absent' => $absent,
                    'rate' => $members > 0 ? (int) round($present / $members * 100) : null,
                    'live' => in_array($id, $liveIds, true),
                    'date' => $date,
                ];
            })
            ->sortByDesc('present')
            ->values();

        $students = (int) $classrooms->sum('memberships_count');
        $present = (int) $rows->sum('present');
        $absent = (int) $rows->sum('absent');

        return Inertia::render('Instructor/AttendanceOverview', [
            'filters' => ['date' => $date],
            'stats' => [
                'classes' => $classrooms->count(),
                'students' => $students,
                'present' => $present,
                'absent' => $absent,
                'rate' => $students > 0 ? (int) round($present / $students * 100) : null,
            ],
            'report' => [
                'date' => $date,
                'date_label' => Carbon::createFromFormat('Y-m-d', $date)->format('D, j M Y'),
                'today' => now()->toDateString(),
                'rows' => $this->paginateCollection($rows, $request),
                'trend' => $this->trend($ids, $date, $students),
            ],
        ]);
    }

    /**
     * Shows the attendance register for one classroom, with spreadsheet and
     * PDF export links. Three views are available via the `mode` query:
     * `day` (default, one day across all sessions that day), `session`
     * (one call session, picked with `session_id`) and `aggregate`
     * (all sessions held so far, per student).
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with optional `date`, `mode` and `session_id` query values.
     * @param  Classroom  $classroom  Classroom to report on.
     * @return Response Inertia response rendering `Instructor/Attendance` with payload keys `classroom`, `mode`, `sessions`, `selectedSession`, `report`, and `today`.
     */
    public function show(Request $request, Classroom $classroom): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('viewAttendance', $classroom);

        $classroom->load('course:id,title');

        $mode = $request->query('mode');
        $mode = in_array($mode, ['session', 'aggregate'], true) ? $mode : 'day';

        $sessions = $this->attendance->sessionOptions($classroom);
        $selectedSession = null;

        if ($mode === 'aggregate') {
            $report = $this->attendance->aggregateReport($classroom);
        } elseif ($mode === 'session') {
            $sessionId = filter_var($request->query('session_id'), FILTER_VALIDATE_INT);
            $session = $sessionId === false || $sessionId === null
                ? $this->attendance->latestSession($classroom)
                : $classroom->callSessions()->whereKey($sessionId)->first();

            if ($session instanceof CallSession) {
                $report = $this->attendance->sessionReport($classroom, $session);
                $selectedSession = $report['session'];
            } else {
                $report = $this->attendance->sessionReport($classroom, $this->attendance->latestSession($classroom) ?? new CallSession([
                    'classroom_id' => $classroom->getKey(),
                ]));
                $selectedSession = null;
            }
        } else {
            $date = $this->attendance->date($request->query('date'));
            $report = $this->attendance->report($classroom, $date);
        }

        return Inertia::render('Instructor/Attendance', [
            'classroom' => [
                'id' => (int) $classroom->getKey(),
                'name' => (string) $classroom->name,
                'join_code' => (string) $classroom->join_code,
                'course' => $classroom->course?->title,
                'requires_school_id' => $classroom->requiresSchoolId(),
                'school_id_label' => $classroom->schoolIdLabel(),
            ],
            'mode' => $mode,
            'sessions' => $sessions,
            'selectedSession' => $selectedSession,
            'report' => [
                'mode' => $report['mode'],
                'date' => $report['date'],
                'date_label' => $report['date_label'],
                'present' => $report['present'],
                'absent' => $report['absent'],
                'total' => count($report['rows']),
                'total_sessions' => $report['total_sessions'] ?? null,
                'session' => $report['session'] ?? null,
                'rows' => $this->paginateCollection(collect($report['rows']), $request),
            ],
            'today' => now()->toDateString(),
        ]);
    }

    /**
     * Returns the number of distinct students present for each of the seven
     * days ending on the selected date.
     *
     * @param  list<int>  $classroomIds  Classroom IDs to include.
     * @param  string  $date  Selected date in Y-m-d format, used as the last day.
     * @param  int  $total  Total student count used as the denominator for rates.
     * @return list<array{date: string, label: string, day: string, present: int, total: int, rate: int|null}>
     */
    private function trend(array $classroomIds, string $date, int $total): array
    {
        $end = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        $start = $end->copy()->subDays(6);

        $counts = $classroomIds === []
            ? collect()
            : AttendanceRecord::query()
                ->whereIn('classroom_id', $classroomIds)
                ->whereDate('attended_on', '>=', $start->toDateString())
                ->whereDate('attended_on', '<=', $end->toDateString())
                ->selectRaw('attended_on, count(distinct user_id) as present')
                ->groupBy('attended_on')
                ->toBase()
                ->get()
                ->mapWithKeys(static fn (object $row): array => [
                    substr((string) $row->attended_on, 0, 10) => (int) $row->present,
                ]);

        $days = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $day = $start->copy()->addDays($offset);
            $present = (int) $counts->get($day->toDateString(), 0);

            $days[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('D'),
                'day' => $day->format('j M'),
                'present' => $present,
                'total' => $total,
                'rate' => $total > 0 ? (int) round($present / $total * 100) : null,
            ];
        }

        return $days;
    }
}
