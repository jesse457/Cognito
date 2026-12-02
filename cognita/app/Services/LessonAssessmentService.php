<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\LessonAssessmentAgent;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Models\AssessmentAttempt;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonAssessment;
use App\Models\LessonProgress;
use App\Models\StudentWeakness;
use App\Models\User;
use App\Support\LessonText;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes, grades and stores the assessment that follows every lesson.
 *
 * The instructor can author questions; otherwise the AI writes them from the
 * lesson body. If no provider is configured the deterministic fallback still
 * produces a usable paper, so a lesson never dead-ends.
 */
class LessonAssessmentService
{
    public function __construct(
        private LearningAi $ai,
        private CourseAccess $access,
    ) {}

    /** Return the lesson's assessment, writing it the first time it is needed. */
    public function ensureFor(Lesson $lesson, ?User $instructor = null): LessonAssessment
    {
        $assessment = $lesson->assessment()->with('questions')->first();

        if ($assessment !== null && $assessment->questions->isNotEmpty()) {
            return $assessment;
        }

        return $this->generate($lesson, $instructor);
    }

    /** Replace the lesson's paper with a fresh one. */
    public function generate(Lesson $lesson, ?User $instructor = null): LessonAssessment
    {
        $lesson->loadMissing('section.course');

        $course = $lesson->section?->course;
        abort_if($course === null, 404);

        $assessment = $lesson->assessment()->firstOrNew([
            'lesson_id' => $lesson->getKey(),
        ]);

        $assessment->fill([
            'course_id' => $course->getKey(),
            'created_by' => $instructor?->getKey(),
            'title' => $lesson->title.' check',
            'type' => 'quiz',
            'source' => $instructor === null ? 'ai' : 'instructor',
            'pass_percent' => max(1, min(100, (int) config('study.assessment.pass_percent', 70))),
        ])->save();

        $assessment->questions()->delete();

        $count = max(3, min(5, (int) config('study.assessment.questions_per_lesson', 3)));
        $outline = $this->outline($lesson, $course);
        $questions = [];

        if ($this->ai->enabled()) {
            try {
                $response = (new LessonAssessmentAgent($lesson, $outline, $count))->prompt(
                    'Write the lesson assessment now.',
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->ai->timeout(),
                );

                $raw = $response['questions'] ?? [];
                $questions = is_array($raw) ? $this->normaliseQuestions($raw, $count) : [];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if (count($questions) < 3) {
            $questions = $this->fallbackQuestions($lesson, $course, $count);
        }

        foreach ($questions as $position => $question) {
            $assessment->questions()->create([
                'position' => $position,
                'prompt' => $question['prompt'],
                'options' => $question['options'],
                'correct_index' => $question['correct_index'],
                'concept' => $question['concept'],
                'explanation' => $question['explanation'],
            ]);
        }

        return $assessment->refresh()->load('questions');
    }

    /**
     * Grade a submission, update the student's weaknesses and complete the
     * lesson when the pass mark is reached.
     *
     * @param  array<string|int, mixed>  $answers
     */
    public function submit(User $student, LessonAssessment $assessment, array $answers): AssessmentAttempt
    {
        $assessment->loadMissing(['questions', 'lesson.section.course']);

        $lesson = $assessment->lesson;
        $course = $assessment->course;
        $score = 0;
        $stored = [];

        foreach ($assessment->questions as $index => $question) {
            $selected = $answers[(string) $question->getKey()] ?? $answers[$question->getKey()] ?? $answers[$index] ?? null;
            $answerIndex = is_numeric($selected) ? (int) $selected : null;
            $isCorrect = $answerIndex !== null && $answerIndex === (int) $question->correct_index;

            if ($isCorrect) {
                $score++;
            }

            $stored[(string) $question->getKey()] = $answerIndex;
            $this->recordWeakness($student, $course, $lesson, $question->concept, $isCorrect);
        }

        $total = $assessment->questions->count();
        $percent = $total > 0 ? (int) round($score / $total * 100) : 0;
        $passed = $percent >= (int) $assessment->pass_percent;

        $attempt = AssessmentAttempt::query()->create([
            'lesson_assessment_id' => $assessment->getKey(),
            'user_id' => $student->getKey(),
            'score' => $score,
            'total' => $total,
            'percent' => $percent,
            'passed' => $passed,
            'answers' => $stored,
            'completed_at' => now(),
        ]);

        $this->recordProgress($student, $lesson, $passed);

        if ($passed) {
            $this->access->completeEnrollment($student, $course);
        }

        return $attempt;
    }

    /**
     * The lesson material the assessment model is allowed to use.
     *
     * @return array<string, mixed>
     */
    public function outline(Lesson $lesson, Course $course): array
    {
        $excerpt = max(200, (int) config('study.assessment.excerpt_characters', 1600));

        return [
            'lesson_id' => (int) $lesson->getKey(),
            'title' => $lesson->title,
            'section' => $lesson->section?->title,
            'course' => $course->title,
            'summary' => LessonText::summary($lesson->content, $lesson->title),
            'content' => Str::limit(LessonText::plain($lesson->content), $excerpt),
            'keywords' => LessonText::keywords($lesson->title.' '.($lesson->content ?? ''), 8),
        ];
    }

    private function recordProgress(User $student, Lesson $lesson, bool $passed): void
    {
        $progress = LessonProgress::query()->firstOrCreate(
            [
                'user_id' => $student->getKey(),
                'lesson_id' => $lesson->getKey(),
            ],
            [
                'status' => LessonProgressStatus::InProgress,
                'last_viewed_at' => now(),
            ],
        );

        if ($progress->isCompleted()) {
            return;
        }

        $progress->forceFill([
            'status' => $passed ? LessonProgressStatus::Completed : LessonProgressStatus::InProgress,
            'last_viewed_at' => now(),
            'completed_at' => $passed ? now() : null,
        ])->save();
    }

    private function recordWeakness(User $student, Course $course, Lesson $lesson, string $concept, bool $correct): void
    {
        $concept = Str::limit(trim($concept) !== '' ? trim($concept) : $lesson->title, 160, '');

        $weakness = StudentWeakness::query()->firstOrCreate(
            [
                'user_id' => $student->getKey(),
                'course_id' => $course->getKey(),
                'concept' => $concept,
            ],
            [
                'lesson_id' => $lesson->getKey(),
                'mastery' => 0,
                'attempts' => 0,
                'correct' => 0,
            ],
        );

        $weakness->attempts = (int) $weakness->attempts + 1;
        $weakness->correct = (int) $weakness->correct + ($correct ? 1 : 0);
        $weakness->mastery = (int) round($weakness->correct / max(1, $weakness->attempts) * 100);
        $weakness->lesson_id = $lesson->getKey();
        $weakness->last_assessed_at = now();
        $weakness->save();
    }

    /**
     * Keep only well-formed AI questions, filling a short option list.
     *
     * @param  array<int, mixed>  $raw
     * @return list<array{prompt: string, options: list<string>, correct_index: int, concept: string, explanation: string}>
     */
    private function normaliseQuestions(array $raw, int $limit): array
    {
        $questions = [];
        $seen = [];

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $prompt = trim((string) ($item['prompt'] ?? ''));

            if ($prompt === '' || isset($seen[mb_strtolower($prompt)])) {
                continue;
            }

            $options = collect($item['options'] ?? [])
                ->filter(fn ($option): bool => is_string($option) && trim($option) !== '')
                ->map(fn (string $option): string => trim($option))
                ->unique()
                ->values();

            $correctIndex = (int) ($item['correct_index'] ?? -1);

            if ($options->count() < 2 || $correctIndex < 0 || $correctIndex >= $options->count()) {
                continue;
            }

            $options = $this->fillOptions($options->all());

            $seen[mb_strtolower($prompt)] = true;
            $questions[] = [
                'prompt' => $prompt,
                'options' => $options,
                'correct_index' => $correctIndex,
                'concept' => trim((string) ($item['concept'] ?? '')) ?: 'Lesson concept',
                'explanation' => trim((string) ($item['explanation'] ?? '')) ?: 'Review the lesson for the reasoning behind this answer.',
            ];

            if (count($questions) >= $limit) {
                break;
            }
        }

        return $questions;
    }

    /**
     * A deterministic paper for offline use and provider outages.
     *
     * @return list<array{prompt: string, options: list<string>, correct_index: int, concept: string, explanation: string}>
     */
    private function fallbackQuestions(Lesson $lesson, Course $course, int $limit): array
    {
        $summary = LessonText::summary($lesson->content, $lesson->title);
        $keywords = LessonText::keywords($lesson->title.' '.($lesson->content ?? ''), 8);
        $section = $lesson->section?->title ?? $course->title;
        $others = $this->otherLessons($course, $lesson);

        $otherTitles = $others->pluck('title')->filter()->values()->all();
        $otherSummaries = $others
            ->map(fn (Lesson $other): string => LessonText::summary($other->content, $other->title))
            ->filter()
            ->values()
            ->all();

        $questions = [];

        $questions[] = $this->question(
            'Which statement best summarises "'.$lesson->title.'"?',
            $summary,
            [...$otherSummaries, 'A live class announcement', 'An unrelated administrative note'],
            0,
            $lesson->title,
            'The lesson summary is: '.$summary,
        );

        $keyword = $keywords[0] ?? $lesson->title;
        $questions[] = $this->question(
            'Which concept is most closely covered in "'.$lesson->title.'"?',
            $keyword,
            [...array_slice($keywords, 1), ...$otherTitles, 'None of these concepts'],
            0,
            $keyword,
            '"'.$keyword.'" is a key concept in this lesson.',
        );

        $questions[] = $this->question(
            'Which part of the course contains "'.$lesson->title.'"?',
            $section,
            [...$course->sections->pluck('title')->filter()->reject(fn (string $title): bool => $title === $section)->values()->all(), 'A different course', 'The community feed'],
            0,
            $lesson->title,
            '"'.$lesson->title.'" is part of "'.$section.'".',
        );

        return array_slice($questions, 0, $limit);
    }

    /**
     * @param  list<string>  $distractors
     * @return array{prompt: string, options: list<string>, correct_index: int, concept: string, explanation: string}
     */
    private function question(string $prompt, string $correct, array $distractors, int $position, string $concept, string $explanation): array
    {
        $options = [];

        foreach ([...$distractors, $correct] as $option) {
            $option = trim($option);

            if ($option === '' || in_array($option, $options, true)) {
                continue;
            }

            $options[] = $option;
        }

        $options = $this->fillOptions($options);
        $correctIndex = array_search($correct, $options, true);
        $correctIndex = $correctIndex === false ? 0 : (int) $correctIndex;

        if ($position >= 0 && $position < count($options)) {
            $value = $options[$correctIndex];
            array_splice($options, $correctIndex, 1);
            array_splice($options, $position, 0, [$value]);
            $correctIndex = $position;
        }

        return [
            'prompt' => $prompt,
            'options' => array_values($options),
            'correct_index' => $correctIndex,
            'concept' => $concept,
            'explanation' => $explanation,
        ];
    }

    /**
     * @param  list<string>  $options
     * @return list<string>
     */
    private function fillOptions(array $options): array
    {
        foreach (['None of these statements', 'A different course topic', 'An administrative note', 'A live class announcement'] as $filler) {
            if (count($options) >= 4) {
                break;
            }

            if (! in_array($filler, $options, true)) {
                $options[] = $filler;
            }
        }

        return array_slice(array_values($options), 0, 4);
    }

    /** @return Collection<int, Lesson> */
    private function otherLessons(Course $course, Lesson $lesson): Collection
    {
        $course->loadMissing([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        return $course->sections
            ->flatMap->lessons
            ->reject(fn (Lesson $other): bool => (int) $other->getKey() === (int) $lesson->getKey())
            ->values();
    }
}
