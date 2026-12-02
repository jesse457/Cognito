<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\StudentTutorAgent;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\StudentWeakness;
use App\Models\User;
use App\Support\LessonText;
use Generator;
use Illuminate\Support\Str;
use Laravel\Ai\Streaming\Events\Error as StreamError;
use Laravel\Ai\Streaming\Events\TextDelta;
use Throwable;

/**
 * Answers a student's question with their own weakness history in the prompt.
 *
 * The weakness rows say which concepts the student has missed before; the
 * current lesson says what they are looking at now. When no AI provider is
 * configured the same context becomes a grounded local study note.
 */
class StudyAssistant
{
    public function __construct(
        private LearningAi $ai,
    ) {}

    /**
     * @return array{
     *     answer: string,
     *     source: 'ai'|'local',
     *     context: array<string, mixed>
     * }
     */
    public function answer(User $student, Course $course, ?Lesson $lesson, string $question): array
    {
        $context = $this->contextFor($student, $course, $lesson);
        $answer = null;
        $source = 'local';

        if ($this->ai->enabled()) {
            try {
                $response = (new StudentTutorAgent(
                    studentName: $student->name,
                    courseTitle: $course->title,
                    learningContext: $this->formatContext($context),
                ))->prompt(
                    $question,
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->ai->timeout(),
                );

                $text = trim((string) $response);

                if ($text !== '') {
                    $answer = $text;
                    $source = 'ai';
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $answer ??= $this->fallbackAnswer($context, $question);

        return [
            'answer' => $answer,
            'source' => $source,
            'context' => $this->viewContext($context),
        ];
    }

    /**
     * Stream the tutor's answer as compact events for the browser.
     *
     * Each event is one of: start, delta, notice, done. If the provider fails
     * before producing text, the same grounded local answer is streamed instead.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function streamAnswer(User $student, Course $course, ?Lesson $lesson, string $question): Generator
    {
        $context = $this->contextFor($student, $course, $lesson);
        $answer = '';
        $source = 'local';
        $notice = null;

        yield ['type' => 'start'];

        if ($this->ai->enabled()) {
            try {
                $stream = (new StudentTutorAgent(
                    studentName: $student->name,
                    courseTitle: $course->title,
                    learningContext: $this->formatContext($context),
                ))->stream(
                    $question,
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->ai->timeout(),
                );

                foreach ($stream as $event) {
                    if ($event instanceof TextDelta) {
                        $answer .= $event->delta;
                        $source = 'ai';

                        yield ['type' => 'delta', 'text' => $event->delta];
                    } elseif ($event instanceof StreamError) {
                        $notice = $event->message;
                    }
                }
            } catch (Throwable $exception) {
                report($exception);

                if ($answer !== '') {
                    $notice = 'The answer was interrupted before it finished.';
                }
            }
        }

        if ($answer === '') {
            $source = 'local';
            $answer = $this->fallbackAnswer($context, $question);

            foreach (str_split($answer, 160) as $chunk) {
                yield ['type' => 'delta', 'text' => $chunk];
            }
        }

        if ($notice !== null) {
            yield ['type' => 'notice', 'message' => $notice];
        }

        yield [
            'type' => 'done',
            'source' => $source,
            'context' => $this->viewContext($context),
        ];
    }

    /** @param array<string, mixed> $context */
    private function viewContext(array $context): array
    {
        return [
            'counts' => $context['counts'],
            'current' => $context['lesson'],
            'weak' => array_slice($context['weak'], 0, 3),
            'mastered' => array_slice($context['mastered'], 0, 3),
        ];
    }

    /** @return array<string, mixed> */
    private function contextFor(User $student, Course $course, ?Lesson $lesson): array
    {
        $rows = StudentWeakness::query()
            ->where('user_id', $student->getKey())
            ->where('course_id', $course->getKey())
            ->orderBy('mastery')
            ->orderByDesc('last_assessed_at')
            ->limit(12)
            ->get();

        $weak = $rows
            ->where('mastery', '<', 70)
            ->map(fn (StudentWeakness $row): array => [
                'concept' => $row->concept,
                'mastery' => (int) $row->mastery,
                'lesson_id' => $row->lesson_id,
                'status_label' => 'Needs review',
            ])
            ->values()
            ->all();

        $mastered = $rows
            ->where('mastery', '>=', 70)
            ->map(fn (StudentWeakness $row): array => [
                'concept' => $row->concept,
                'mastery' => (int) $row->mastery,
                'lesson_id' => $row->lesson_id,
                'status_label' => 'Mastered',
            ])
            ->values()
            ->all();

        return [
            'course' => ['title' => $course->title],
            'lesson' => $lesson === null ? null : [
                'title' => $lesson->title,
                'summary' => LessonText::summary($lesson->content, $lesson->title),
            ],
            'lesson_content' => $lesson === null ? null : Str::limit(LessonText::plain($lesson->content), 1600),
            'weak' => $weak,
            'mastered' => $mastered,
            'counts' => [
                'weak' => count($weak),
                'mastered' => count($mastered),
            ],
        ];
    }

    /** @param array<string, mixed> $context */
    private function formatContext(array $context): string
    {
        $lines = ['Course: '.$context['course']['title']];

        $lesson = $context['lesson'];

        if (is_array($lesson)) {
            $lines[] = 'Current lesson: '.$lesson['title'];
            $lines[] = 'Current lesson summary: '.$lesson['summary'];
        }

        if (filled($context['lesson_content'] ?? null)) {
            $lines[] = 'Current lesson material: '.$context['lesson_content'];
        }

        $lines[] = 'Concepts mastered: '.$this->names($context['mastered']);
        $lines[] = 'Concepts that need review: '.$this->names($context['weak']);

        return implode("\n", $lines);
    }

    /** @param list<array<string, mixed>> $rows */
    private function names(array $rows): string
    {
        if ($rows === []) {
            return 'none yet';
        }

        return implode(', ', array_map(
            static fn (array $row): string => $row['concept'].' ('.$row['mastery'].'%)',
            $rows,
        ));
    }

    /** @param array<string, mixed> $context */
    private function fallbackAnswer(array $context, string $question): string
    {
        $lesson = $context['lesson'];
        $lessonTitle = is_array($lesson) ? $lesson['title'] : null;
        $candidates = LessonText::sentences((string) ($context['lesson_content'] ?? ''));

        $best = null;
        $bestScore = 0;

        foreach ($candidates as $candidate) {
            $score = LessonText::relevance($question, $candidate);

            if ($score > $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        $parts = [];

        if ($best !== null) {
            $parts[] = $lessonTitle === null ? $best : 'From "'.$lessonTitle.'": '.$best;
        } elseif (is_array($lesson)) {
            $parts[] = '"'.$lesson['title'].'" focuses on '.Str::finish(Str::lower((string) $lesson['summary']), '.').'';
        } else {
            $parts[] = 'Open a lesson and I can ground the answer in the material you are studying.';
        }

        if ($context['weak'] !== []) {
            $weak = implode(', ', array_map(
                static fn (array $row): string => $row['concept'],
                array_slice($context['weak'], 0, 3),
            ));

            $parts[] = 'Your assessment history marks '.$weak.' as worth revisiting, so review that before moving on.';
        }

        if ($context['mastered'] !== []) {
            $strong = implode(', ', array_map(
                static fn (array $row): string => $row['concept'],
                array_slice($context['mastered'], 0, 2),
            ));

            $parts[] = 'You have already shown strength in '.$strong.', so try connecting this idea to it.';
        }

        $parts[] = 'Ask me to explain any concept above with an example, or to check your understanding with a short question.';

        return implode("\n\n", $parts);
    }
}
