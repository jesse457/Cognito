<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Concerns\RespondsWithAssistantStream;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\AskAssistantRequest;
use App\Models\Course;
use App\Models\User;
use App\Services\StudentAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows the student assistant page and answers questions using the courses
 * the student is enrolled in. Lesson specific questions are handled by the
 * lesson tutor.
 */
class AssistantController extends Controller
{
    use RespondsWithAssistantStream;

    /**
     * Shows the student assistant page with the courses the student is
     * enrolled in.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  StudentAssistant  $assistant  Assistant service that returns enrolled courses.
     * @return Response Inertia response rendering `Student/Assistant` with payload keys `chat_url` and `courses`. Each course contains id, title, and lessons.
     */
    public function index(Request $request, StudentAssistant $assistant): Response
    {
        /** @var User $student */
        $student = $request->user();

        $courses = $assistant->enrolledCourses($student);

        return Inertia::render('Student/Assistant', [
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'lessons' => $course->sections->sum(fn ($section): int => $section->lessons->count()),
            ])->values()->all(),
        ]);
    }

    /**
     * Answers one student question using the courses the student is enrolled
     * in.
     *
     * No database records are written by this method. The response is streamed
     * when the client accepts text/event-stream. Otherwise the buffered answer
     * is returned as JSON with a `data` key.
     *
     * @param  AskAssistantRequest  $request  Validated question and conversation history.
     * @param  StudentAssistant  $assistant  Assistant service that answers the question.
     */
    public function store(AskAssistantRequest $request, StudentAssistant $assistant): JsonResponse|StreamedResponse
    {
        /** @var User $student */
        $student = $request->user();

        /** @var array{question: string} $data */
        $data = $request->validated();
        $history = $request->history();

        return $this->assistantResponse(
            $assistant->streamFor($student, $data['question'], $history),
            fn (): array => $assistant->answer($student, $data['question'], $history),
            (string) $request->header('Accept'),
        );
    }
}
