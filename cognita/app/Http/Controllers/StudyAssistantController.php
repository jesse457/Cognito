<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\User;
use App\Services\StudyAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Answers lesson questions from the lesson tutor for a student.
 */
class StudyAssistantController extends Controller
{
    /**
     * Answers one student question about the current lesson.
     *
     * No database records are written by this method. The answer is streamed
     * when the client accepts text/event-stream. Otherwise it is returned as
     * JSON.
     *
     * @param  Request  $request  Request with a validated `question` and optional `history`.
     * @param  Lesson  $lesson  Lesson the question is about.
     * @param  StudyAssistant  $assistant  Lesson tutor service that prepares the answer.
     * @return JsonResponse|StreamedResponse JSON responses contain a `data` key with the assistant answer.
     */
    public function store(Request $request, Lesson $lesson, StudyAssistant $assistant): JsonResponse|StreamedResponse
    {
        $this->authorize('view', $lesson);

        /** @var array{question: string, history?: list<array{role: string, text: string}>} $data */
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:1000'],
            'history' => ['sometimes', 'array', 'max:8'],
            'history.*.role' => ['required_with:history', 'string', 'in:student,tutor'],
            'history.*.text' => ['required_with:history', 'string', 'min:1', 'max:2000'],
        ]);

        $history = $data['history'] ?? [];

        $course = $lesson->section?->course;

        abort_if($course === null, 404);

        /** @var User $student */
        $student = $request->user();

        if (str_contains((string) $request->header('Accept'), 'text/event-stream')) {
            return response()->stream(function () use ($assistant, $student, $course, $lesson, $data, $history): void {
                foreach ($assistant->streamAnswer($student, $course, $lesson, $data['question'], $history) as $event) {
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
            'data' => $assistant->answer($student, $course, $lesson, $data['question'], $history),
        ]);
    }
}
