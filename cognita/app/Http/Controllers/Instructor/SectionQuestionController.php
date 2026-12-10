<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\AssessmentQuestionType;
use App\Enums\LessonType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSectionQuestionsRequest;
use App\Models\Lesson;
use App\Models\Section;
use App\Services\SectionQuestionGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Section question bank for the textbook editor.
 *
 * AI drafts questions from the section's lessons; nothing is a question
 * until the instructor reviews it here and saves. Saving writes (or
 * replaces) the assessment of a "Section check" quiz lesson in the
 * section, reusing the same paper students already sit after a lesson.
 */
class SectionQuestionController extends Controller
{
    public function __construct(private readonly SectionQuestionGenerator $generator) {}

    public function generate(Request $request, Section $section): JsonResponse
    {
        $this->authorizeSection($section);

        $data = $request->validate([
            'count' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        return response()->json([
            'data' => [
                'questions' => $this->generator->drafts($section, (int) ($data['count'] ?? 5)),
                'source' => 'ai',
            ],
        ]);
    }

    public function store(StoreSectionQuestionsRequest $request, Section $section): RedirectResponse
    {
        $this->authorizeSection($section);

        /** @var list<array{type: string, prompt: string, options?: list<string>, correct_index?: int|null, concept?: string|null, explanation?: string|null, model_answer?: string|null, key_points?: list<string>|null}> $questions */
        $questions = $request->validated('questions');

        $lesson = $this->sectionCheckLesson($section);

        $assessment = $lesson->assessment()->firstOrNew(['lesson_id' => $lesson->getKey()]);
        $assessment->fill([
            'course_id' => $section->course_id,
            'created_by' => $request->user()?->getKey(),
            'title' => $section->title.' check',
            'type' => 'quiz',
            'source' => 'instructor',
            'pass_percent' => max(1, min(100, (int) config('services.study.assessment.pass_percent', 70))),
        ])->save();

        $assessment->questions()->delete();

        foreach (array_values($questions) as $position => $question) {
            $isEssay = $question['type'] === AssessmentQuestionType::Essay->value;

            $assessment->questions()->create([
                'position' => $position,
                'type' => $question['type'],
                'prompt' => $question['prompt'],
                'options' => $isEssay ? null : array_values($question['options'] ?? []),
                'correct_index' => $isEssay ? null : ($question['correct_index'] ?? null),
                'concept' => $question['concept'] ?? '',
                'explanation' => $question['explanation'] ?? null,
                'model_answer' => $question['model_answer'] ?? null,
                'key_points' => $question['key_points'] ?? null,
            ]);
        }

        return back()->with('success', 'Section questions saved to “'.$lesson->title.'”.');
    }

    private function authorizeSection(Section $section): void
    {
        $course = $section->course()->first();
        abort_if($course === null, 404);

        $this->authorize('manageCurriculum', $course);
    }

    /** The quiz lesson that carries this section's reviewed questions. */
    private function sectionCheckLesson(Section $section): Lesson
    {
        return $section->lessons()->firstOrCreate(
            ['title' => 'Section check'],
            [
                'type' => LessonType::Quiz,
                'status' => 'draft',
                'content' => 'Answer the section check questions at the end of this section.',
                'duration_minutes' => 10,
                'position' => (int) $section->lessons()->max('position') + 1,
            ],
        );
    }
}
