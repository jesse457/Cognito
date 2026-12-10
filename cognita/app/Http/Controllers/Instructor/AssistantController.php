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
 * The instructor's subject-matter assistant: drafts outlines, lesson
 * material and questions from the instructor's own courses. Drafts are
 * text only — saving stays in the curriculum screens.
 */
class AssistantController extends Controller
{
    use RespondsWithAssistantStream;

    public function index(Request $request, InstructorAssistant $assistant): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $courses = $assistant->ownedCourses($instructor);

        return Inertia::render('Instructor/Assistant', [
            'chat_url' => '/instructor/assistant/chat',
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'status' => $course->status->value,
                'status_label' => $course->status->label(),
                'lessons' => $course->sections->sum(fn ($section): int => $section->lessons->count()),
            ])->values()->all(),
        ]);
    }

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
