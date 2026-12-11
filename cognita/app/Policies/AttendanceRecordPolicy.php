<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

/**
 * Defines authorization for attendance records.
 *
 * A student can view their own attendance record. The classroom instructor can view attendance records for the classroom.
 */
class AttendanceRecordPolicy
{
    /** Determines whether the user may view the attendance record. */
    public function view(User $actor, AttendanceRecord $record): bool
    {
        return $actor->is($record->student)
            || ($record->classroom !== null && app(ClassroomPolicy::class)->viewAttendance($actor, $record->classroom));
    }

    /** Determines whether the user may send attendance pings for the record. */
    public function ping(User $actor, AttendanceRecord $record): bool
    {
        return $actor->is($record->student);
    }

    /** Determines whether the user may mark the record as left. */
    public function leave(User $actor, AttendanceRecord $record): bool
    {
        return $actor->is($record->student);
    }

    /** Determines whether the user may update the attendance record. */
    public function update(User $actor, AttendanceRecord $record): bool
    {
        return $record->classroom !== null && app(ClassroomPolicy::class)->viewAttendance($actor, $record->classroom);
    }
}
