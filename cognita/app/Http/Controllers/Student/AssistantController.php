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
 * The student's workspace assistant: answers across the courses they are
 * enrolled in (see {@see StudentAssistant} for the scope rules). The
 * per-lesson tutor stays on the lesson page.
 */
class AssistantController extends Controller
{
    use RespondsWithAssistantStream;

    public function index(Request $request, StudentAssistant $assistant): Response
    {
        /** @var User $student */
        $student = $request->user();

        $courses = $assistant->enrolledCourses($student);

        return Inertia::render('Student/Assistant', [
            'chat_url' => '/student/assistant/chat',
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'lessons' => $course->sections->sum(fn ($section): int => $section->lessons->count()),
            ])->values()->all(),
        ]);
    }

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
