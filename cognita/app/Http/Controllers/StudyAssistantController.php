<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\User;
use App\Services\StudyAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The lesson tutor: one question, answered with the student's own weakness history. */
class StudyAssistantController extends Controller
{
    public function store(Request $request, Lesson $lesson, StudyAssistant $assistant): JsonResponse|StreamedResponse
    {
        $this->authorize('view', $lesson);

        /** @var array{question: string} $data */
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $course = $lesson->section?->course;

        abort_if($course === null, 404);

        /** @var User $student */
        $student = $request->user();

        if (str_contains((string) $request->header('Accept'), 'text/event-stream')) {
            return response()->stream(function () use ($assistant, $student, $course, $lesson, $data): void {
                foreach ($assistant->streamAnswer($student, $course, $lesson, $data['question']) as $event) {
                    $payload = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

                    if ($payload === false) {
                        continue;
                    }

                    echo 'data: '.$payload."\n\n";

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                }
            }, headers: [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache, no-transform',
                'X-Accel-Buffering' => 'no',
            ]);
        }

        return response()->json([
            'data' => $assistant->answer($student, $course, $lesson, $data['question']),
        ]);
    }
}
