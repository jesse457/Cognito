<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\CourseAssessmentAgent;
use App\Enums\AssessmentStatus;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\KnowledgeNode;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Support\LessonText;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes, grades and explains the final test of a course.
 *
 * The AI produces the questions from the course outline; when no provider is
 * configured, or the provider fails, the same paper is built deterministically
 * from the lesson summaries. Either way the result is stored once, so the
 * student sees the same test until they submit or explicitly retake it.
 */
class CourseAssessmentService
{
    public function __construct(
        private KnowledgeGraph $graph,
        private LearningAi $ai,
    ) {}

    public function courseCompleted(User $student, Course $course): bool
    {
        $lessonIds = Lesson::query()
            ->where('status', LessonStatus::Published)
            ->whereHas('section', fn ($query) => $query->where('course_id', $course->getKey()))
            ->pluck('id');

        if ($lessonIds->isEmpty()) {
            return false;
        }

        $completed = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->whereIn('lesson_id', $lessonIds)
            ->where('status', LessonProgressStatus::Completed)
            ->count();

        return $completed >= $lessonIds->count();
    }

    public function forStudent(User $student, Course $course): ?CourseAssessment
    {
        return CourseAssessment::query()
            ->where('user_id', $student->getKey())
            ->where('course_id', $course->getKey())
            ->with('answers')
            ->first();
    }

    /** Return the existing paper, or write the first one. */
    public function ensureFor(User $student, Course $course): CourseAssessment
    {
        $assessment = $this->forStudent($student, $course);

        if ($assessment !== null && ($assessment->isReady() || $assessment->isCompleted())) {
            return $assessment;
        }

        return $this->generate($student, $course, $assessment);
    }

    /** Build a fresh paper, replacing any previous attempt. */
    public function generate(User $student, Course $course, ?CourseAssessment $assessment = null): CourseAssessment
    {
        $this->graph->syncCourse($course);

        $assessment ??= $this->forStudent($student, $course) ?? new CourseAssessment([
            'user_id' => (int) $student->getKey(),
            'course_id' => (int) $course->getKey(),
        ]);

        $assessment->fill([
            'status' => AssessmentStatus::Generating,
            'questions' => [],
            'total_questions' => 0,
            'score' => null,
            'percent' => null,
            'summary' => null,
            'weaknesses' => [],
            'strengths' => [],
            'generated_at' => null,
            'completed_at' => null,
        ])->save();

        $assessment->answers()->delete();

        $outline = $this->outline($course);

        if ($outline === []) {
            $assessment->forceFill([
                'status' => AssessmentStatus::Failed,
                'summary' => 'This course has no published lessons yet.',
            ])->save();

            return $assessment->refresh();
        }

        $count = $this->questionCount(count($outline));
        $questions = [];

        if ($this->ai->enabled()) {
            try {
                $response = (new CourseAssessmentAgent($course, $outline, $count))->prompt(
                    'Write the final assessment for this course now.',
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->ai->timeout(),
                );

                $raw = $response['questions'] ?? [];

                $questions = is_array($raw) ? $this->normaliseQuestions($raw, $outline, $count) : [];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if (count($questions) < 3) {
            $questions = $this->fallbackQuestions($outline, $count);
        }

        $assessment->forceFill([
            'status' => AssessmentStatus::Ready,
            'questions' => $questions,
            'total_questions' => count($questions),
            'generated_at' => now(),
        ])->save();

        return $assessment->refresh();
    }

    /**
     * Grade one submission and write the result back into the student's graph.
     *
     * @param  array<string|int, mixed>  $answers  Keyed by question id (or index).
     */
    public function submit(User $student, CourseAssessment $assessment, array $answers): CourseAssessment
    {
        $assessment->loadMissing(['answers', 'course']);

        $questions = $assessment->questions ?? [];
        $score = 0;
        $results = [];
        $weaknesses = [];
        $strengths = [];

        foreach ($questions as $index => $question) {
            $questionId = (string) ($question['id'] ?? $index);
            $selected = $answers[$questionId] ?? $answers[$index] ?? null;
            $answerIndex = is_numeric($selected) ? (int) $selected : null;
            $correctIndex = (int) ($question['correct_index'] ?? -1);
            $isCorrect = $answerIndex !== null && $answerIndex === $correctIndex;

            if ($isCorrect) {
                $score++;
            }

            CourseAssessmentAnswer::query()->updateOrCreate(
                [
                    'course_assessment_id' => (int) $assessment->getKey(),
                    'question_index' => $index,
                ],
                [
                    'question_id' => $questionId,
                    'answer_index' => $answerIndex,
                    'is_correct' => $isCorrect,
                    'concept' => $question['concept'] ?? null,
                    'lesson_id' => $question['lesson_id'] ?? null,
                    'feedback' => $question['explanation'] ?? null,
                ],
            );

            $nodeId = (int) ($question['node_id'] ?? 0);
            $key = $nodeId > 0 ? 'node-'.$nodeId : 'lesson-'.(int) ($question['lesson_id'] ?? 0);

            if ($nodeId > 0) {
                $results[$nodeId] ??= ['correct' => 0, 'wrong' => 0];
                $results[$nodeId][$isCorrect ? 'correct' : 'wrong']++;
            }

            if ($isCorrect) {
                $strengths[$key] ??= [
                    'node_id' => $nodeId > 0 ? $nodeId : null,
                    'lesson_id' => $question['lesson_id'] ?? null,
                    'concept' => $question['concept'] ?? $question['lesson_title'] ?? 'Concept',
                    'lesson_title' => $question['lesson_title'] ?? null,
                ];
            } else {
                $weaknesses[$key] ??= [
                    'node_id' => $nodeId > 0 ? $nodeId : null,
                    'lesson_id' => $question['lesson_id'] ?? null,
                    'concept' => $question['concept'] ?? $question['lesson_title'] ?? 'Concept',
                    'lesson_title' => $question['lesson_title'] ?? null,
                    'missed' => 0,
                    'advice' => 'Review "'.($question['lesson_title'] ?? $question['concept'] ?? 'this lesson').'" and try the explanation again.',
                ];

                $weaknesses[$key]['missed']++;
            }
        }

        $this->graph->recordAssessment($student, $assessment->course, $results);

        $total = count($questions);
        $percent = $total > 0 ? (int) round($score / $total * 100) : 0;

        $assessment->forceFill([
            'status' => AssessmentStatus::Completed,
            'score' => $score,
            'percent' => $percent,
            'weaknesses' => array_values($weaknesses),
            'strengths' => array_values($strengths),
            'summary' => $this->summaryFor($score, $total, array_values($weaknesses), array_values($strengths)),
            'completed_at' => now(),
        ])->save();

        return $assessment->refresh();
    }

    /**
     * The course material the assessment model is allowed to use.
     *
     * @return list<array<string, mixed>>
     */
    public function outline(Course $course): array
    {
        $course->loadMissing([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        $nodes = KnowledgeNode::query()
            ->where('course_id', $course->getKey())
            ->get()
            ->keyBy('lesson_id');

        $excerpt = max(200, (int) config('study.assessment.excerpt_characters', 1600));

        return $course->sections
            ->flatMap(fn ($section) => $section->lessons->map(fn (Lesson $lesson): array => [
                'lesson_id' => (int) $lesson->getKey(),
                'node_id' => (int) ($nodes->get($lesson->getKey())?->getKey() ?? 0),
                'title' => $lesson->title,
                'section' => $section->title,
                'summary' => LessonText::summary($lesson->content, $lesson->title),
                'content' => Str::limit(LessonText::plain($lesson->content), $excerpt),
                'keywords' => LessonText::keywords($lesson->title.' '.($lesson->content ?? ''), 8),
            ]))
            ->values()
            ->all();
    }

    private function questionCount(int $lessonCount): int
    {
        $configured = max(3, (int) config('study.assessment.questions', 8));

        return max(3, min($configured, $lessonCount * 2));
    }

    /**
     * Keep only well-formed AI questions, and attach the graph identity.
     *
     * @param  array<int, mixed>  $raw
     * @param  list<array<string, mixed>>  $outline
     * @return list<array<string, mixed>>
     */
    private function normaliseQuestions(array $raw, array $outline, int $limit): array
    {
        $byLesson = collect($outline)->keyBy('lesson_id');
        $questions = [];
        $seen = [];

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $lessonId = (int) ($item['lesson_id'] ?? 0);
            $lesson = $byLesson->get($lessonId);

            if ($lesson === null) {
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

            foreach ([
                'None of the above',
                'A different lesson concept',
                'Not covered in this course',
                'An unrelated statement',
            ] as $filler) {
                if ($options->count() >= 4) {
                    break;
                }

                if (! $options->contains($filler)) {
                    $options->push($filler);
                }
            }

            while ($options->count() < 4) {
                $options->push('Option '.($options->count() + 1));
            }

            $seen[mb_strtolower($prompt)] = true;

            $questions[] = [
                'id' => 'q'.(count($questions) + 1),
                'lesson_id' => (int) $lesson['lesson_id'],
                'node_id' => (int) $lesson['node_id'],
                'lesson_title' => $lesson['title'],
                'concept' => trim((string) ($item['concept'] ?? $lesson['title'])) ?: $lesson['title'],
                'prompt' => $prompt,
                'options' => $options->take(4)->values()->all(),
                'correct_index' => $correctIndex,
                'explanation' => trim((string) ($item['explanation'] ?? '')) ?: 'Review "'.$lesson['title'].'" for the reasoning behind this answer.',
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
     * @param  list<array<string, mixed>>  $outline
     * @return list<array<string, mixed>>
     */
    private function fallbackQuestions(array $outline, int $limit): array
    {
        $titles = array_values(array_map(static fn (array $lesson): string => (string) $lesson['title'], $outline));
        $summaries = array_values(array_map(static fn (array $lesson): string => (string) $lesson['summary'], $outline));
        $sections = array_values(array_unique(array_map(static fn (array $lesson): string => (string) $lesson['section'], $outline)));

        $questions = [];

        for ($index = 0; $index < $limit; $index++) {
            $lesson = $outline[$index % count($outline)];
            $variant = intdiv($index, count($outline)) % 3;
            $position = $index % 4;

            if ($variant === 0) {
                $prompt = 'Which lesson covers this idea? "'.Str::limit((string) $lesson['summary'], 180).'"';
                $correct = (string) $lesson['title'];
                $distractors = $this->without($titles, $correct);
                $explanation = 'This idea is introduced in "'.$lesson['title'].'".';
            } elseif ($variant === 1) {
                $prompt = 'Which statement best summarises "'.$lesson['title'].'"?';
                $correct = Str::limit((string) $lesson['summary'], 180);
                $distractors = $this->without($summaries, $correct);
                $explanation = 'The lesson summary is: '.$lesson['summary'];
            } else {
                $section = trim((string) $lesson['section']) ?: (string) $lesson['title'];
                $prompt = 'Which part of the course contains "'.$lesson['title'].'"?';
                $correct = $section;
                $distractors = $this->without($sections, $correct);
                $explanation = '"'.$lesson['title'].'" is part of "'.$section.'".';
            }

            [$options, $correctIndex] = $this->optionsWithCorrect($correct, $distractors, $position);

            $questions[] = [
                'id' => 'q'.($index + 1),
                'lesson_id' => (int) $lesson['lesson_id'],
                'node_id' => (int) $lesson['node_id'],
                'lesson_title' => (string) $lesson['title'],
                'concept' => (string) $lesson['title'],
                'prompt' => $prompt,
                'options' => $options,
                'correct_index' => $correctIndex,
                'explanation' => $explanation,
            ];
        }

        return $questions;
    }

    /**
     * @param  list<string>  $distractors
     * @return array{0: list<string>, 1: int}
     */
    private function optionsWithCorrect(string $correct, array $distractors, int $position): array
    {
        $generic = [
            'None of these statements',
            'A different course topic',
            'A live class announcement',
            'An administrative note',
        ];

        $options = [];

        foreach ([...$distractors, ...$generic] as $option) {
            $option = trim($option);

            if ($option === '' || $option === $correct || in_array($option, $options, true)) {
                continue;
            }

            $options[] = $option;

            if (count($options) >= 3) {
                break;
            }
        }

        $position = max(0, min(count($options), $position));
        array_splice($options, $position, 0, [$correct]);

        return [array_values($options), $position];
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function without(array $values, string $except): array
    {
        return array_values(array_filter($values, static fn (string $value): bool => $value !== $except));
    }

    /**
     * @param  list<array<string, mixed>>  $weaknesses
     * @param  list<array<string, mixed>>  $strengths
     */
    private function summaryFor(int $score, int $total, array $weaknesses, array $strengths): string
    {
        $percent = $total > 0 ? (int) round($score / $total * 100) : 0;
        $strong = collect($strengths)->pluck('concept')->unique()->take(2)->implode(' and ');
        $weak = collect($weaknesses)->pluck('concept')->unique()->take(3)->implode(', ');

        $parts = ["You scored {$score} of {$total} ({$percent}%)."];

        if ($strong !== '') {
            $parts[] = 'Strongest: '.$strong.'.';
        }

        $parts[] = $weak !== ''
            ? 'Focus next on '.$weak.'.'
            : 'No weak areas were detected in this paper.';

        return implode(' ', $parts);
    }
}
