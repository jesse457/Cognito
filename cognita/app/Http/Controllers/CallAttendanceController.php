<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Classroom;
use App\Services\AttendanceTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives browser heartbeat and leave requests for attendance records
 * created when a student joins a call.
 */
class CallAttendanceController extends Controller
{
    public function __construct(private readonly AttendanceTracker $attendance) {}

    /**
     * Records a heartbeat for one attendance record and returns its last seen
     * time.
     *
     * Updates the attendance record in the database. Aborts with 404 when the
     * record does not belong to the classroom.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the attendance record.
     * @param  AttendanceRecord  $attendance  Attendance record to update.
     * @return JsonResponse JSON body contains `data` with `last_seen_at`.
     */
    public function ping(Request $request, Classroom $classroom, AttendanceRecord $attendance): JsonResponse
    {
        $this->authorize('ping', $attendance);
        abort_unless((int) $attendance->classroom_id === (int) $classroom->getKey(), 404);

        $this->attendance->ping($attendance);

        return response()->json([
            'data' => ['last_seen_at' => $attendance->last_seen_at?->toIso8601String()],
        ]);
    }

    /**
     * Marks one attendance record as left and returns its leave time.
     *
     * Updates the attendance record in the database. Aborts with 404 when the
     * record does not belong to the classroom.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the attendance record.
     * @param  AttendanceRecord  $attendance  Attendance record to update.
     * @return JsonResponse JSON body contains `data` with `left_at`.
     */
    public function leave(Request $request, Classroom $classroom, AttendanceRecord $attendance): JsonResponse
    {
        $this->authorize('leave', $attendance);
        abort_unless((int) $attendance->classroom_id === (int) $classroom->getKey(), 404);

        $this->attendance->leave($attendance);

        return response()->json(['data' => ['left_at' => $attendance->left_at?->toIso8601String()]]);
    }
}
