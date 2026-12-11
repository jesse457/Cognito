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
 * Generates draft questions for a section and saves reviewed questions as
 * the assessment for the section check lesson. Saved questions replace the
 * previous section check assessment.
 */
class SectionQuestionController extends Controller
{
    public function __construct(private readonly SectionQuestionGenerator $generator) {}

    /**
     * Generates draft questions for a section and returns them as JSON.
     *
     * No database records are written. Draft questions are not saved until the
     * instructor reviews and submits them.
     *
     * @param  Request  $request  Request with an optional question `count`.
     * @param  Section  $section  Section to generate questions for.
     * @return JsonResponse JSON body contains a `data` key with `questions` and `source`.
     */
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

    /**
     * Saves reviewed questions as the assessment for the section check lesson
     * and redirects back with a success flash message.
     *
     * Creates the section check lesson when needed, writes the assessment,
     * deletes its previous questions, and creates the submitted questions.
     *
     * @param  StoreSectionQuestionsRequest  $request  Validated reviewed questions.
     * @param  Section  $section  Section that owns the questions.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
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

        return back()->with('success', 'The section questions were saved to “'.$lesson->title.'”.');
    }

    /**
     * Checks that the instructor may manage the course that owns the section.
     *
     * Aborts with 404 when the section has no course.
     *
     * @param  Section  $section  Section to authorize.
     */
    private function authorizeSection(Section $section): void
    {
        $course = $section->course()->first();
        abort_if($course === null, 404);

        $this->authorize('manageCurriculum', $course);
    }

    /**
     * Returns the quiz lesson that holds the section check questions, creating
     * it when needed.
     *
     * @param  Section  $section  Section that owns the lesson.
     */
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
