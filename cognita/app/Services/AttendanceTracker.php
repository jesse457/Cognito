<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Tracks automatic attendance for classroom calls.
 *
 * One instructor call session has one attendance record per student. Leaving the call closes the record. Rejoining the same session reopens the record and adds further attendance time. Records are closed when the instructor ends the class.
 */
class AttendanceTracker
{
    /**
     * The period after the last heartbeat during which a record still counts as present in the call, in seconds.
     *
     * The browser sends a heartbeat once per minute. Three minutes without a heartbeat is treated as the browser having closed or disconnected.
     */
    public const PRESENT_WINDOW_SECONDS = 180;

    /**
     * Creates or resumes the attendance record for a student in one instructor call session. If the student rejoins, the first join time and accumulated seconds are kept, and the time away from the call is not counted. This method writes to the database.
     */
    public function start(Classroom $classroom, User $student, CallSession $session): AttendanceRecord
    {
        $now = now();

        $record = AttendanceRecord::query()
            ->where('call_session_id', $session->getKey())
            ->where('user_id', $student->getKey())
            ->first();

        if ($record !== null) {
            if ($record->left_at === null) {
                $this->accumulate($record, $now);
            }

            $record->forceFill([
                'left_at' => null,
                'last_seen_at' => $now,
                'school_id' => $record->school_id ?? $this->schoolIdFor($classroom, $student),
            ])->save();

            return $record;
        }

        return AttendanceRecord::query()->create([
            'classroom_id' => $classroom->getKey(),
            'call_session_id' => $session->getKey(),
            'user_id' => $student->getKey(),
            'school_id' => $this->schoolIdFor($classroom, $student),
            'attended_on' => $now->toDateString(),
            'joined_at' => $now,
            'last_seen_at' => $now,
            'present_seconds' => 0,
        ]);
    }

    /**
     * Creates an attendance record for a student in a session if one does not already exist, without changing accumulated attendance time. The call heartbeat calls this method every few seconds. This method writes to the database only when it creates a new record.
     */
    public function attach(Classroom $classroom, User $student, CallSession $session): AttendanceRecord
    {
        $now = now();

        $record = AttendanceRecord::query()->firstOrCreate(
            [
                'call_session_id' => $session->getKey(),
                'user_id' => $student->getKey(),
            ],
            [
                'classroom_id' => $classroom->getKey(),
                'school_id' => $this->schoolIdFor($classroom, $student),
                'attended_on' => $now->toDateString(),
                'joined_at' => $now,
                'last_seen_at' => $now,
                'present_seconds' => 0,
            ],
        );

        if (blank($record->school_id)) {
            $schoolId = $this->schoolIdFor($classroom, $student);

            if ($schoolId !== null) {
                $record->forceFill(['school_id' => $schoolId])->save();
            }
        }

        return $record;
    }

    /** Records a heartbeat for an attendance record. Accumulates attendance time and updates the last seen time in the database. If the call has ended, the record is returned unchanged. */
    public function ping(AttendanceRecord $record): AttendanceRecord
    {
        if ($record->callSession?->ended_at !== null) {
            return $record;
        }

        $now = now();

        if ($record->left_at === null) {
            $this->accumulate($record, $now);
        }

        // A heartbeat from another browser tab reopens a record that a closing tab marked as left. The time between the two events is not counted.
        $record->forceFill([
            'last_seen_at' => $now,
            'left_at' => null,
        ])->save();

        return $record;
    }

    /** Marks an attendance record as left. Accumulates attendance time and saves the last seen and left times to the database. Does nothing if the record is already marked as left. */
    public function leave(AttendanceRecord $record): void
    {
        if ($record->left_at !== null) {
            return;
        }

        $now = now();

        $this->accumulate($record, $now);

        $record->forceFill([
            'last_seen_at' => $now,
            'left_at' => $now,
        ])->save();
    }

    /**
     * Closes every open attendance record for the classroom. Called when the instructor ends the class. This method writes to the database.
     */
    public function closeOpenForClassroom(Classroom $classroom): void
    {
        AttendanceRecord::query()
            ->where('classroom_id', $classroom->getKey())
            ->whereNull('left_at')
            ->get()
            ->each(fn (AttendanceRecord $record) => $this->leave($record));
    }

    /**
     * Returns the attendance record id and classroom id. The client builds
     * the ping and leave paths from these ids.
     *
     * @return array{id: int, classroom_id: int}
     */
    public function payload(AttendanceRecord $record): array
    {
        return [
            'id' => (int) $record->getKey(),
            'classroom_id' => (int) $record->classroom_id,
        ];
    }

    /**
     * Returns how many students are currently in a call for each given classroom. A record counts as present while it is open and its last heartbeat is within {@see self::PRESENT_WINDOW_SECONDS}. A student may have several records in one day, so the result counts students and not records. This method reads from the database.
     *
     * @param  iterable<int>  $classroomIds
     * @return array<int, int> classroom id, then the number of students in the call
     */
    public function presentNowByClassroom(iterable $classroomIds): array
    {
        $ids = collect($classroomIds)->map(static fn ($id): int => (int) $id)->all();

        if ($ids === []) {
            return [];
        }

        return AttendanceRecord::query()
            ->whereIn('classroom_id', $ids)
            ->whereNull('left_at')
            ->where('last_seen_at', '>=', now()->subSeconds(self::PRESENT_WINDOW_SECONDS))
            ->groupBy('classroom_id')
            ->selectRaw('classroom_id, count(distinct user_id) as present')
            ->toBase()
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->classroom_id => (int) $row->present])
            ->all();
    }

    /**
     * Returns the attendance report for a classroom on the given date. The report includes present and absent counts and one row per student. This method reads from the database.
     *
     * @return array{
     *     classroom: string,
     *     requires_school_id: bool,
     *     school_id_label: string,
     *     date: string,
     *     date_label: string,
     *     present: int,
     *     absent: int,
     *     rows: list<array{
     *         id: int,
     *         name: string,
     *         email: string,
     *         school_id: string|null,
     *         status: string,
     *         first_joined: string,
     *         last_seen: string,
     *         sessions: int,
     *         duration_seconds: int,
     *         duration: string
     *     }>
     * }
     */
    public function report(Classroom $classroom, string $date): array
    {
        $students = $classroom->students()
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email']);

        $records = AttendanceRecord::query()
            ->where('classroom_id', $classroom->getKey())
            ->where('attended_on', $date)
            ->get()
            ->groupBy('user_id');

        $memberships = $classroom->memberships()
            ->get(['student_id', 'school_id'])
            ->keyBy('student_id');

        $rows = $students->map(function (User $student) use ($records, $memberships): array {
            /** @var Collection<int, AttendanceRecord> $sessions */
            $sessions = $records->get($student->getKey(), collect());
            $first = $sessions->sortBy('joined_at')->first();
            $last = $sessions->sortByDesc('last_seen_at')->first();
            $seconds = (int) $sessions->sum(fn (AttendanceRecord $record): int => $record->seconds());

            $schoolId = null;

            foreach ($sessions as $sessionRecord) {
                if (filled($sessionRecord->school_id)) {
                    $schoolId = $sessionRecord->school_id;

                    break;
                }
            }

            $schoolId ??= $memberships->get((int) $student->getKey())?->school_id;

            return [
                'id' => (int) $student->getKey(),
                'name' => (string) $student->name,
                'email' => (string) $student->email,
                'school_id' => $schoolId,
                'status' => $sessions->isNotEmpty() ? 'Present' : 'Absent',
                'first_joined' => $first?->joined_at->format('H:i') ?? '-',
                'last_seen' => $last?->last_seen_at->format('H:i') ?? '-',
                'sessions' => $sessions->count(),
                'duration_seconds' => $seconds,
                'duration' => $this->duration($seconds),
            ];
        })->values()->all();

        $present = count(array_filter($rows, static fn (array $row): bool => $row['status'] === 'Present'));

        return [
            'classroom' => (string) $classroom->name,
            'requires_school_id' => $classroom->requiresSchoolId(),
            'school_id_label' => $classroom->schoolIdLabel(),
            'date' => $date,
            'date_label' => Carbon::createFromFormat('Y-m-d', $date)->format('D, j M Y'),
            'present' => $present,
            'absent' => count($rows) - $present,
            'rows' => $rows,
        ];
    }

    /** Returns the given date if it is a valid date in Y-m-d format. Otherwise, returns today's date. */
    public function date(?string $value): string
    {
        if (
            is_string($value)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) === 1
            && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
        ) {
            return $value;
        }

        return now()->toDateString();
    }

    /** Returns the school identifier recorded on the student's membership, when the class collects one. */
    private function schoolIdFor(Classroom $classroom, User $student): ?string
    {
        $schoolId = $classroom->membershipFor($student)?->school_id;

        return is_string($schoolId) && trim($schoolId) !== '' ? trim($schoolId) : null;
    }

    /**
     * Adds the time since the last known activity to the accumulated attendance total. The added time is capped at the presence window, so a long disconnect does not add a full hour of attendance.
     */
    private function accumulate(AttendanceRecord $record, Carbon $now): void
    {
        if ($record->last_seen_at === null) {
            return;
        }

        $elapsed = max(0, $now->getTimestamp() - $record->last_seen_at->getTimestamp());
        $elapsed = min($elapsed, self::PRESENT_WINDOW_SECONDS);

        $record->forceFill([
            'present_seconds' => (int) $record->present_seconds + $elapsed,
        ]);
    }

    /** Formats a duration in seconds for an attendance report. */
    private function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }

        $minutes = intdiv($seconds, 60);
        $remaining = $seconds % 60;

        return $remaining === 0 ? $minutes.'m' : $minutes.'m '.$remaining.'s';
    }
}
