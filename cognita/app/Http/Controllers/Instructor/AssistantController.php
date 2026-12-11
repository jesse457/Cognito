<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Concerns\RespondsWithAssistantStream;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\AskAssistantRequest;
use App\Models\Course;
use App\Models\User;
use App\Services\InstructorAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows the instructor assistant page and answers questions using the
 * instructor's own courses. Answers are text only. Saving content remains in
 * the curriculum screens.
 */
class AssistantController extends Controller
{
    use RespondsWithAssistantStream;

    /**
     * Shows the instructor assistant page with the instructor's courses.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  InstructorAssistant  $assistant  Assistant service that returns the instructor's courses.
     * @return Response Inertia response rendering `Instructor/Assistant` with payload keys `chat_url` and `courses`. Each course contains id, title, status, status_label, and lessons.
     */
    public function index(Request $request, InstructorAssistant $assistant): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $courses = $assistant->ownedCourses($instructor);

        return Inertia::render('Instructor/Assistant', [
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'status' => $course->status->value,
                'status_label' => $course->status->label(),
                'lessons' => $course->sections->sum(fn ($section): int => $section->lessons->count()),
            ])->values()->all(),
        ]);
    }

    /**
     * Answers one instructor question using the instructor's own courses.
     *
     * No database records are written by this method. The response is streamed
     * when the client accepts text/event-stream. Otherwise the buffered answer
     * is returned as JSON with a `data` key.
     *
     * @param  AskAssistantRequest  $request  Validated question and conversation history.
     * @param  InstructorAssistant  $assistant  Assistant service that answers the question.
     */
    public function store(AskAssistantRequest $request, InstructorAssistant $assistant): JsonResponse|StreamedResponse
    {
        /** @var User $instructor */
        $instructor = $request->user();

        /** @var array{question: string} $data */
        $data = $request->validated();
        $history = $request->history();

        return $this->assistantResponse(
            $assistant->streamFor($instructor, $data['question'], $history),
            fn (): array => $assistant->answer($instructor, $data['question'], $history),
            (string) $request->header('Accept'),
        );
    }
}
