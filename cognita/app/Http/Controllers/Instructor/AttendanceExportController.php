<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Exports\AttendanceExport;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\User;
use App\Services\AttendanceTracker;
use App\Services\ClassroomAccess;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads the attendance report for one classroom as a PDF or
 * spreadsheet file.
 */
class AttendanceExportController extends Controller
{
    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly AttendanceTracker $attendance,
    ) {}

    /**
     * Downloads the attendance report for one classroom as a PDF or
     * spreadsheet file. The `mode` query selects the day register
     * (default, `date` query), one call session (`mode=session` with
     * `session_id`), or the whole-class aggregate (`mode=aggregate`).
     *
     * No database records are written. A `pdf` format returns a PDF response.
     * Any other format returns an Excel download.
     *
     * @param  Request  $request  Request with optional `date`, `mode` and `session_id` query values.
     * @param  Classroom  $classroom  Classroom to report on.
     * @param  string  $format  Requested export format. Use `pdf` for a PDF file.
     * @return Response|JsonResponse PDF or spreadsheet download response for the attendance report.
     */
    public function __invoke(Request $request, Classroom $classroom, string $format): Response|JsonResponse
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('exportAttendance', $classroom);

        $mode = $request->query('mode');

        if ($mode === 'aggregate') {
            $report = $this->attendance->aggregateReport($classroom);
            $base = 'attendance-aggregate-'.(Str::slug($classroom->name) ?: 'class');
        } elseif ($mode === 'session') {
            $sessionId = filter_var($request->query('session_id'), FILTER_VALIDATE_INT);
            $session = $sessionId === false || $sessionId === null
                ? $this->attendance->latestSession($classroom)
                : $classroom->callSessions()->whereKey($sessionId)->first();

            if ($session === null) {
                abort(404, 'That session was not found for this class.');
            }

            $report = $this->attendance->sessionReport($classroom, $session);
            $base = 'attendance-session-'.(Str::slug($classroom->name) ?: 'class').'-'.$report['date'].'-'.$session->getKey();
        } else {
            $date = $this->attendance->date($request->query('date'));
            $report = $this->attendance->report($classroom, $date);
            $base = 'attendance-'.(Str::slug($classroom->name) ?: 'class').'-'.$date;
        }

        if ($format === 'pdf') {
            $pdf = new Dompdf(['isRemoteEnabled' => false]);
            $pdf->loadHtml(view('attendance.pdf', ['report' => $report])->render());
            $pdf->setPaper('a4', 'landscape');
            $pdf->render();

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$base.'.pdf"',
            ]);
        }

        return Excel::download(new AttendanceExport($report), $base.'.xlsx', ExcelWriter::XLSX);
    }
}
