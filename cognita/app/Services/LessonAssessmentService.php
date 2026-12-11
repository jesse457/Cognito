<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\LessonAssessmentAgent;
use App\Ai\Agents\LessonEssayGraderAgent;
use App\Enums\AssessmentQuestionType;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Jobs\GenerateLessonAssessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentQuestion;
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
 * Writes, grades and stores the assessment for a lesson.
 *
 * The instructor can author questions. Otherwise, the AI writes questions from the lesson content. If no provider is configured, a deterministic local fallback writes the questions. Lessons that make up a large share of their course also receive an essay question. Essays are graded by the AI when possible and by a local keyword check otherwise. This service writes assessments, questions, attempts, progress and weakness records to the database. It calls the AI provider over HTTP when the provider is enabled.
 */
class LessonAssessmentService
{
    /** Creates the service with the learning AI service and the course access service. */
    public function __construct(
        private LearningAi $ai,
        private CourseAccess $access,
    ) {}

    /** Returns the existing assessment for the lesson if one has already been written and has questions. Otherwise, returns null. */
    public function existingFor(Lesson $lesson): ?LessonAssessment
    {
        $assessment = $lesson->assessment()->with('questions')->first();

        return $assessment !== null && $assessment->questions->isNotEmpty() ? $assessment : null;
    }

    /** Returns the lesson assessment. If no assessment with questions exists, generates one. Generation writes to the database and may call the AI provider. */
    public function ensureFor(Lesson $lesson, ?User $instructor = null): LessonAssessment
    {
        return $this->existingFor($lesson) ?? $this->generate($lesson, $instructor);
    }

    /**
     * Queues a job to write the lesson assessment so that the current page is not delayed. With a synchronous queue, the job runs after the response has been sent.
     */
    public function queueGeneration(Lesson $lesson, bool $refresh = false): void
    {
        $job = new GenerateLessonAssessment($lesson, $refresh);

        dispatch($job)
            ->afterResponse(config('queue.default') === 'sync');
    }

    /** Replaces the assessment for the lesson with a new assessment and new questions. Writes the assessment and questions to the database. Calls the AI provider over HTTP if it is enabled, and otherwise uses local fallback questions. */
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
            'title' => $lesson->title.' assessment',
            'type' => 'quiz',
            'source' => $instructor === null ? 'ai' : 'instructor',
            'pass_percent' => max(1, min(100, (int) config('services.study.assessment.pass_percent', 70))),
        ])->save();

        $assessment->questions()->delete();

        $isMajor = $this->isMajorLesson($lesson, $course);
        $count = $this->quizQuestionCount($isMajor);
        $essayCount = $isMajor ? $this->essayQuestionCount() : 0;
        $outline = $this->outline($lesson, $course);
        $questions = [];

        if ($this->ai->enabled()) {
            try {
                $response = (new LessonAssessmentAgent($lesson, $outline, $count, $essayCount))->prompt(
                    'Write the lesson assessment now.',
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->ai->timeout(),
                );

                $raw = $response['questions'] ?? [];
                $questions = is_array($raw) ? $this->normaliseQuestions($raw, $count, $essayCount) : [];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $multipleChoice = array_filter(
            $questions,
            static fn (array $question): bool => $question['type'] === AssessmentQuestionType::MultipleChoice->value,
        );

        if (count($multipleChoice) < 3) {
            $questions = $this->fallbackQuestions($lesson, $course, $count);
        }

        if ($essayCount > 0 && ! $this->containsEssay($questions)) {
            $questions[] = $this->fallbackEssay($lesson, $course);
        }

        foreach ($questions as $position => $question) {
            $assessment->questions()->create([
                'position' => $position,
                'type' => $question['type'],
                'prompt' => $question['prompt'],
                'options' => $question['options'],
                'correct_index' => $question['correct_index'],
                'concept' => $question['concept'],
                'explanation' => $question['explanation'],
                'model_answer' => $question['model_answer'] ?? null,
                'key_points' => $question['key_points'] ?? null,
            ]);
        }

        return $assessment->refresh()->load('questions');
    }

    /**
     * Grades a submission, updates the student's weakness records, and completes the lesson if the pass mark is reached. Writes an attempt record to the database. Updates lesson progress and, when the course is completed, the enrollment. May call the AI provider to grade essays.
     *
     * @param  array<string|int, mixed>  $answers
     */
    public function submit(User $student, LessonAssessment $assessment, array $answers): AssessmentAttempt
    {
        $assessment->loadMissing(['questions', 'lesson.section.course']);

        $lesson = $assessment->lesson;
        $course = $assessment->course;
        $selections = [];

        foreach ($assessment->questions as $index => $question) {
            $selected = $answers[(string) $question->getKey()] ?? $answers[$question->getKey()] ?? $answers[$index] ?? null;

            $selections[$question->getKey()] = $question->isEssay()
                ? (is_string($selected) ? Str::limit(trim($selected), 5000, '') : '')
                : (is_numeric($selected) ? (int) $selected : null);
        }

        $feedback = $this->gradeEssays($assessment, $selections);
        $score = 0;
        $stored = [];

        foreach ($assessment->questions as $question) {
            $key = (string) $question->getKey();
            $answer = $selections[$question->getKey()] ?? null;
            $isCorrect = $question->isEssay()
                ? (bool) ($feedback[$key]['correct'] ?? false)
                : ($answer !== null && (int) $answer === (int) $question->correct_index);

            if ($isCorrect) {
                $score++;
            }

            $stored[$key] = $answer;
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
            'feedback' => $feedback === [] ? null : $feedback,
            'completed_at' => now(),
        ]);

        $this->recordProgress($student, $lesson, $passed);

        if ($passed) {
            $this->access->completeEnrollment($student, $course);
        }

        return $attempt;
    }

    /**
     * Returns the lesson material that the assessment model may use. The result includes an excerpt of the lesson content, a summary and keywords. This method reads lesson data only.
     *
     * @return array<string, mixed>
     */
    public function outline(Lesson $lesson, Course $course): array
    {
        $excerpt = max(200, (int) config('services.study.assessment.excerpt_characters', 1600));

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

    /**
     * Returns whether a lesson counts as a major lesson. A major lesson is long and makes up a large share of its course, based on the configured thresholds.
     */
    private function isMajorLesson(Lesson $lesson, Course $course): bool
    {
        $minimumWords = max(1, (int) config('services.study.assessment.major_lesson.min_words', 350));
        $words = $this->lessonWords($lesson);

        if ($words < $minimumWords) {
            return false;
        }

        $course->loadMissing('sections.lessons');

        $sizes = $course->sections
            ->flatMap->lessons
            ->map(fn (Lesson $item): int => $this->lessonWords($item));

        if ($sizes->isEmpty()) {
            return false;
        }

        $total = (int) $sizes->sum();
        $average = $total / max(1, $sizes->count());
        $share = $total > 0 ? $words / $total : 0.0;
        $averageMultiple = max(1.0, (float) config('services.study.assessment.major_lesson.average_multiple', 1.5));
        $courseShare = max(0.0, min(1.0, (float) config('services.study.assessment.major_lesson.course_share', 0.2)));

        return $share >= $courseShare || $words >= $average * $averageMultiple;
    }

    /** Returns the number of words in the plain text of the lesson content. */
    private function lessonWords(Lesson $lesson): int
    {
        return str_word_count(LessonText::plain($lesson->content));
    }

    /** Returns the configured number of multiple choice questions for a lesson. Limited to between 3 and 8. */
    private function quizQuestionCount(bool $isMajor): int
    {
        $default = $isMajor ? 4 : 5;
        $key = $isMajor ? 'services.study.assessment.major_lesson.quiz_questions' : 'services.study.assessment.questions_per_lesson';

        return max(3, min(8, (int) config($key, $default)));
    }

    /** Returns the configured number of essay questions for a major lesson. Limited to between 0 and 2. */
    private function essayQuestionCount(): int
    {
        return max(0, min(2, (int) config('services.study.assessment.major_lesson.essay_questions', 1)));
    }

    /** Creates or updates the student's lesson progress record in the database. Sets the status to completed if the attempt passed, and otherwise sets it to in progress. Does nothing if progress is already completed. */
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

    /** Creates or updates the student's weakness record for a concept in the database. Updates the attempt count, correct count, mastery score and last assessed time. */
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
     * Keeps only well-formed questions from AI output and fills short option lists. Duplicate prompts are removed. Essay questions and multiple choice questions are limited separately.
     *
     * @param  array<int, mixed>  $raw
     * @return list<array{type: string, prompt: string, options: list<string>, correct_index: int|null, concept: string, explanation: string|null, model_answer?: string, key_points?: list<string>}>
     */
    private function normaliseQuestions(array $raw, int $quizLimit, int $essayLimit): array
    {
        $multipleChoice = [];
        $essays = [];
        $seen = [];

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $prompt = trim((string) ($item['prompt'] ?? ''));

            if ($prompt === '' || isset($seen[mb_strtolower($prompt)])) {
                continue;
            }

            $type = AssessmentQuestionType::tryFrom(strtolower(trim((string) ($item['type'] ?? ''))))
                ?? AssessmentQuestionType::MultipleChoice;
            $concept = trim((string) ($item['concept'] ?? '')) ?: 'Lesson concept';
            $explanation = trim((string) ($item['explanation'] ?? ''));

            if ($type === AssessmentQuestionType::Essay) {
                if ($essayLimit <= 0 || count($essays) >= $essayLimit) {
                    continue;
                }

                $keyPoints = collect($item['key_points'] ?? [])
                    ->filter(fn ($point): bool => is_string($point) && trim($point) !== '')
                    ->map(fn (string $point): string => trim($point))
                    ->unique()
                    ->values()
                    ->all();

                $modelAnswer = trim((string) ($item['model_answer'] ?? ''));

                if ($modelAnswer === '') {
                    $modelAnswer = $explanation;
                }

                $seen[mb_strtolower($prompt)] = true;
                $essays[] = [
                    'type' => AssessmentQuestionType::Essay->value,
                    'prompt' => $prompt,
                    'options' => [],
                    'correct_index' => null,
                    'concept' => $concept,
                    'explanation' => $explanation !== '' ? $explanation : 'Compare your answer with the model answer and the key ideas.',
                    'model_answer' => $modelAnswer !== '' ? $modelAnswer : $prompt,
                    'key_points' => $keyPoints,
                ];

                continue;
            }

            if ($quizLimit <= 0 || count($multipleChoice) >= $quizLimit) {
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

            if ($correctIndex >= count($options)) {
                continue;
            }

            $seen[mb_strtolower($prompt)] = true;
            $multipleChoice[] = [
                'type' => AssessmentQuestionType::MultipleChoice->value,
                'prompt' => $prompt,
                'options' => $options,
                'correct_index' => $correctIndex,
                'concept' => $concept,
                'explanation' => $explanation !== '' ? $explanation : 'Review the lesson for the reasoning behind this answer.',
            ];
        }

        return [...$multipleChoice, ...$essays];
    }

    /**
     * Returns whether the given questions include an essay question.
     *
     * @param  list<array{type: string}>  $questions
     */
    private function containsEssay(array $questions): bool
    {
        foreach ($questions as $question) {
            if ($question['type'] === AssessmentQuestionType::Essay->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * Grades every essay question in one AI call if the provider is enabled. Essays that the AI does not grade are graded with a local keyword check.
     *
     * @param  array<int|string, mixed>  $selections
     * @return array<string, array{correct: bool, feedback: string}>
     */
    private function gradeEssays(LessonAssessment $assessment, array $selections): array
    {
        $essays = $assessment->questions
            ->filter(fn (AssessmentQuestion $question): bool => $question->isEssay());

        if ($essays->isEmpty()) {
            return [];
        }

        $payload = $essays
            ->map(fn (AssessmentQuestion $question): array => [
                'prompt' => $question->prompt,
                'model_answer' => (string) $question->model_answer,
                'key_points' => $question->key_points ?? [],
                'answer' => (string) ($selections[$question->getKey()] ?? ''),
            ])
            ->values()
            ->all();

        $results = [];

        if ($this->ai->enabled()) {
            $lesson = $assessment->lesson;
            $course = $assessment->course;

            if ($lesson !== null && $course !== null) {
                try {
                    $response = (new LessonEssayGraderAgent($lesson, $this->outline($lesson, $course), $payload))->prompt(
                        'Grade the essay answers now.',
                        provider: $this->ai->provider(),
                        model: $this->ai->model(),
                        timeout: $this->ai->timeout(),
                    );

                    $raw = $response['results'] ?? [];
                    $raw = is_array($raw) ? $raw : [];

                    foreach ($essays->values() as $index => $question) {
                        $item = $raw[$index] ?? null;

                        if (! is_array($item) || ! array_key_exists('correct', $item)) {
                            continue;
                        }

                        $results[(string) $question->getKey()] = [
                            'correct' => (bool) $item['correct'],
                            'feedback' => trim((string) ($item['feedback'] ?? '')),
                        ];
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        foreach ($essays as $question) {
            $key = (string) $question->getKey();

            if (! isset($results[$key])) {
                $results[$key] = $this->gradeEssayLocally($question, (string) ($selections[$question->getKey()] ?? ''));
            }
        }

        return $results;
    }

    /**
     * Grades one essay answer locally by checking its length and coverage of keywords from the model answer and key points. Returns whether the answer is correct and feedback text for the student.
     *
     * @return array{correct: bool, feedback: string}
     */
    private function gradeEssayLocally(AssessmentQuestion $question, string $answer): array
    {
        $answer = trim($answer);
        $minimumWords = max(1, (int) config('services.study.assessment.essay.min_words', 20));

        if ($answer === '' || str_word_count($answer) < $minimumWords) {
            return [
                'correct' => false,
                'feedback' => 'Write at least '.$minimumWords.' words so your explanation can be graded.',
            ];
        }

        $reference = trim(implode(' ', array_filter([
            (string) $question->model_answer,
            ...($question->key_points ?? []),
        ])));

        $keywords = LessonText::keywords($reference !== '' ? $reference : $question->prompt, 10);

        if ($keywords === []) {
            return ['correct' => true, 'feedback' => 'Your answer was recorded.'];
        }

        $normalisedAnswer = mb_strtolower($answer);
        $hits = 0;

        foreach ($keywords as $keyword) {
            if (str_contains($normalisedAnswer, $keyword)) {
                $hits++;
            }
        }

        $coverage = $hits / count($keywords);
        $threshold = max(0.0, min(1.0, (float) config('services.study.assessment.essay.keyword_threshold', 0.35)));

        if ($coverage >= $threshold) {
            return ['correct' => true, 'feedback' => 'Your answer covers the main ideas in the lesson.'];
        }

        return [
            'correct' => false,
            'feedback' => 'Your answer misses some key ideas. Revisit the lesson and try to mention '.implode(', ', array_slice($keywords, 0, 3)).'.',
        ];
    }

    /**
     * Returns deterministic fallback multiple choice questions built from the lesson content. Used when no AI provider is configured or when AI output is insufficient.
     *
     * @return list<array{type: string, prompt: string, options: list<string>, correct_index: int, concept: string, explanation: string}>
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
        $otherSections = $course->sections
            ->pluck('title')
            ->filter()
            ->reject(fn (string $title): bool => $title === $section)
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
            1,
            $keyword,
            '"'.$keyword.'" is a key concept in this lesson.',
        );

        $questions[] = $this->question(
            'Which part of the course contains "'.$lesson->title.'"?',
            $section,
            [...$otherSections, 'A different course', 'The community feed'],
            2,
            $lesson->title,
            '"'.$lesson->title.'" is part of "'.$section.'".',
        );

        $secondKeyword = $keywords[1] ?? $lesson->title;
        $questions[] = $this->question(
            'Which of these is another key term in "'.$lesson->title.'"?',
            $secondKeyword,
            [...array_slice($keywords, 2), ...$otherTitles, 'A live class announcement'],
            3,
            $secondKeyword,
            '"'.$secondKeyword.'" is another key term in this lesson.',
        );

        $questions[] = $this->question(
            'Which course does "'.$lesson->title.'" belong to?',
            $course->title,
            [...$otherSections, ...$otherTitles, 'The community feed'],
            0,
            $course->title,
            '"'.$lesson->title.'" is part of the "'.$course->title.'" course.',
        );

        return array_slice($questions, 0, $limit);
    }

    /**
     * Returns a deterministic fallback essay question built from the lesson content, with a model answer and key points.
     *
     * @return array{type: string, prompt: string, options: list<string>, correct_index: null, concept: string, explanation: string, model_answer: string, key_points: list<string>}
     */
    private function fallbackEssay(Lesson $lesson, Course $course): array
    {
        $summary = LessonText::summary($lesson->content, $lesson->title);
        $keywords = array_slice(LessonText::keywords($lesson->title.' '.($lesson->content ?? ''), 8), 0, 5);

        return [
            'type' => AssessmentQuestionType::Essay->value,
            'prompt' => 'In your own words, explain the main idea of "'.$lesson->title.'" and why it matters in this course.',
            'options' => [],
            'correct_index' => null,
            'concept' => $lesson->title,
            'explanation' => 'A strong answer explains the main idea and connects it to the rest of the course.',
            'model_answer' => $summary,
            'key_points' => $keywords,
        ];
    }

    /**
     * Builds one multiple choice question with the correct answer placed at the requested position. Fills the option list if needed.
     *
     * @param  list<string>  $distractors
     * @return array{type: string, prompt: string, options: list<string>, correct_index: int, concept: string, explanation: string}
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
            'type' => AssessmentQuestionType::MultipleChoice->value,
            'prompt' => $prompt,
            'options' => array_values($options),
            'correct_index' => $correctIndex,
            'concept' => $concept,
            'explanation' => $explanation,
        ];
    }

    /**
     * Adds filler options until the option list has four options, then returns at most four options.
     *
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

    /**
     * Returns the other published lessons in the course, excluding the given lesson. This method reads from the database.
     *
     * @return Collection<int, Lesson>
     */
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
