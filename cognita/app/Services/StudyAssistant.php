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
 * Answers a student's question in the context of one course and lesson.
 *
 * The context includes concepts that the student has missed before and concepts that the student has mastered. When no AI provider is configured, the same context is used to build a local answer from the lesson material.
 */
class StudyAssistant
{
    /** Creates the tutor with the learning AI service and the lesson resources service. */
    public function __construct(
        private LearningAi $ai,
        private LessonResources $resources,
    ) {}

    /**
     * Answers a student question for a course and optional lesson. Uses the AI provider if it is enabled and available. Otherwise, returns a local answer from retrieved lesson material. Reads weakness records from the database and lesson material through LessonResources.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{
     *     answer: string,
     *     source: 'ai'|'local',
     *     context: array<string, mixed>,
     *     notice: string|null
     * }
     */
    public function answer(User $student, Course $course, ?Lesson $lesson, string $question, array $history = []): array
    {
        $context = $this->contextFor($student, $course, $lesson, $question, $history);
        $answer = null;
        $source = 'local';
        $notice = null;

        if ($this->ai->enabled()) {
            try {
                $response = (new StudentTutorAgent(
                    studentName: $student->name,
                    courseTitle: $course->title,
                    learningContext: $this->formatContext($context),
                    conversation: $this->conversation($history),
                ))->prompt(
                    $question,
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->timeout(),
                );

                $text = trim((string) $response);

                if ($text !== '') {
                    $answer = $text;
                    $source = 'ai';
                }
            } catch (Throwable $exception) {
                report($exception);

                $notice = $this->offlineNotice();
            }
        }

        if ($answer === null) {
            $answer = $this->fallbackAnswer($context, $question, $history);

            if ($this->ai->enabled() && $notice === null) {
                $notice = $this->offlineNotice();
            }
        }

        return [
            'answer' => $answer,
            'source' => $source,
            'context' => $this->viewContext($context),
            'notice' => $notice,
        ];
    }

    /**
     * Streams a tutor answer as a sequence of events for the browser. Each event has one of the types start, delta, notice or done. If the AI provider fails before producing text, a local answer built from the lesson material is streamed instead.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return Generator<int, array<string, mixed>>
     */
    public function streamAnswer(User $student, Course $course, ?Lesson $lesson, string $question, array $history = []): Generator
    {
        $context = $this->contextFor($student, $course, $lesson, $question, $history);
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
                    conversation: $this->conversation($history),
                ))->stream(
                    $question,
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->timeout(),
                );

                foreach ($stream as $event) {
                    if ($event instanceof TextDelta) {
                        $answer .= $event->delta;
                        $source = 'ai';

                        yield ['type' => 'delta', 'text' => $event->delta];
                    } elseif ($event instanceof StreamError) {
                        $notice = 'The tutor could not finish that answer. Please try again.';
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
            $answer = $this->fallbackAnswer($context, $question, $history);

            if ($this->ai->enabled()) {
                $notice = $this->offlineNotice();
            }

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

    /**
     * Returns counts, current lesson, concept lists and resource titles for display with a tutor answer.
     *
     * @param  array<string, mixed>  $context
     */
    private function viewContext(array $context): array
    {
        return [
            'counts' => $context['counts'],
            'current' => $context['lesson'],
            'weak' => array_slice($context['weak'], 0, 3),
            'mastered' => array_slice($context['mastered'], 0, 3),
            'resources' => array_values(array_unique(array_column($context['resources'], 'source'))),
        ];
    }

    /**
     * Builds the tutor context for a student, course and optional lesson. Reads weakness records from the database. Retrieves lesson passages and materials through LessonResources if a lesson is given.
     *
     * @param  list<array{role: string, text: string}>  $history
     */
    private function contextFor(User $student, Course $course, ?Lesson $lesson, string $question, array $history): array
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

        $retrieved = $lesson === null
            ? ['passages' => [], 'materials' => []]
            : $this->resources->retrieve($lesson, $question, $history);

        return [
            'course' => ['title' => $course->title],
            'lesson' => $lesson === null ? null : [
                'title' => $lesson->title,
                'summary' => LessonText::summary($lesson->content, $lesson->title),
            ],
            'lesson_content' => $lesson === null ? null : Str::limit(LessonText::plain($lesson->content), 1600),
            'weak' => $weak,
            'mastered' => $mastered,
            'resources' => $retrieved['passages'],
            'materials' => $retrieved['materials'],
            'counts' => [
                'weak' => count($weak),
                'mastered' => count($mastered),
            ],
        ];
    }

    /**
     * Formats the tutor context as text for the AI model.
     *
     * @param  array<string, mixed>  $context
     */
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

        if ($context['resources'] !== []) {
            $lines[] = 'Retrieved lesson resources:';

            foreach ($context['resources'] as $index => $passage) {
                $lines[] = '['.($index + 1).'] '.$passage['source'].': '.$passage['text'];
            }
        }

        if ($context['materials'] !== []) {
            $lines[] = 'Attached lesson files: '.implode(', ', array_map(
                static fn (array $material): string => $material['title'].($material['indexed'] ? '' : ' (metadata only)'),
                $context['materials'],
            ));
        }

        $lines[] = 'Concepts mastered: '.$this->names($context['mastered']);
        $lines[] = 'Concepts that need review: '.$this->names($context['weak']);

        return implode("\n", $lines);
    }

    /**
     * Formats concept rows as a comma-separated list with mastery percentages. Returns a statement that no concepts are recorded yet if the list is empty.
     *
     * @param  list<array<string, mixed>>  $rows
     */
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

    /**
     * Returns a local tutor answer without calling the AI provider. Uses retrieved lesson passages when available and otherwise uses the lesson summary or a prompt to open a lesson.
     *
     * @param  array<string, mixed>  $context
     * @param  list<array{role: string, text: string}>  $history
     */
    private function fallbackAnswer(array $context, string $question, array $history = []): string
    {
        $lesson = $context['lesson'];
        $lessonTitle = is_array($lesson) ? $lesson['title'] : null;
        $intent = $this->intent($question);
        $previousQuestion = $this->previousQuestion($history);
        $passages = $context['resources'];
        $parts = [];

        if ($passages !== []) {
            $passage = $passages[0];
            $text = $passage['text'];

            if ($intent === 'simpler') {
                $parts[] = 'In simpler terms: '.$this->simplify($text);

                $terms = LessonText::keywords($text, 4);

                if ($terms !== []) {
                    $parts[] = 'The key words are **'.implode('**, **', $terms).'**.';
                }
            } elseif ($intent === 'example') {
                $example = $passages[1] ?? $passage;
                $prefix = $previousQuestion === null ? '' : 'Following up on "'.$previousQuestion.'": ';
                $parts[] = $prefix.'Here is another way to look at it. '.$example['text'];
                $parts[] = 'Try applying it to a small case you can draw or write down.';
            } elseif ($intent === 'quiz') {
                $terms = LessonText::keywords($text, 2);
                $term = $terms[0] ?? 'this idea';
                $parts[] = 'Quick check: in your own words, what does "'.$term.'" mean in this lesson?';
                $parts[] = 'Answer in one or two sentences, then ask me to check it.';
            } else {
                $prefix = $passage['kind'] === 'lesson' && $lessonTitle !== null
                    ? 'From "'.$lessonTitle.'": '
                    : 'From the lesson resource "'.$passage['source'].'": ';
                $parts[] = $prefix.$text;
            }
        } elseif (is_array($lesson)) {
            $parts[] = '"'.$lesson['title'].'" focuses on '.Str::finish(Str::lower((string) $lesson['summary']), '.').'';
        } else {
            $parts[] = 'Open a lesson and I can ground the answer in the material you are studying.';
        }

        if ($context['weak'] !== [] && ($intent === 'review' || $passages === [])) {
            $weak = implode(', ', array_map(
                static fn (array $row): string => $row['concept'],
                array_slice($context['weak'], 0, 3),
            ));

            $parts[] = 'Your assessment history marks '.$weak.' as worth revisiting, so review that before moving on.';
        }

        if ($context['mastered'] !== [] && $passages === []) {
            $strong = implode(', ', array_map(
                static fn (array $row): string => $row['concept'],
                array_slice($context['mastered'], 0, 2),
            ));

            $parts[] = 'You have already shown strength in '.$strong.', so try connecting this idea to it.';
        }

        $parts[] = match ($intent) {
            'simpler' => 'Ask me to show a concrete example next.',
            'example' => 'Tell me what you notice, and I can explain the next step.',
            'quiz' => 'Send your answer and I will tell you what to tighten.',
            'review' => 'Pick one of those concepts and I will walk through it.',
            default => 'Ask me for a simpler explanation, an example, or a quick check.',
        };

        return implode("\n\n", $parts);
    }

    /** Returns the intent of a student question for the local fallback answer. Possible values are quiz, simpler, example, review and answer. */
    private function intent(string $question): string
    {
        $text = mb_strtolower($question);

        return match (true) {
            str_contains($text, 'quiz') || str_contains($text, 'test me') || str_contains($text, 'check') => 'quiz',
            str_contains($text, 'simpler') || str_contains($text, 'simple') || str_contains($text, 'eli5') => 'simpler',
            str_contains($text, 'example') || str_contains($text, 'demo') || str_contains($text, 'another') => 'example',
            str_contains($text, 'review') || str_contains($text, 'weak') || str_contains($text, 'study first') => 'review',
            default => 'answer',
        };
    }

    /**
     * Returns the most recent student question in the history, or null if there is none.
     *
     * @param  list<array{role: string, text: string}>  $history
     */
    private function previousQuestion(array $history): ?string
    {
        foreach (array_reverse($history) as $message) {
            if (($message['role'] ?? null) === 'student') {
                return $message['text'];
            }
        }

        return null;
    }

    /**
     * Formats recent conversation history as text for the AI model.
     *
     * @param  list<array{role: string, text: string}>  $history
     */
    private function conversation(array $history): string
    {
        if ($history === []) {
            return 'No earlier turns.';
        }

        return implode("\n", array_map(
            static function (array $message): string {
                $role = ($message['role'] ?? '') === 'student' ? 'Student' : 'Tutor';

                return $role.': '.Str::limit((string) ($message['text'] ?? ''), 800);
            },
            array_slice($history, -8),
        ));
    }

    /** Returns the first sentence of the text, limited to 240 characters, for a simpler explanation. */
    private function simplify(string $text): string
    {
        $sentences = LessonText::sentences($text);

        return Str::limit($sentences[0] ?? $text, 240);
    }

    /** Returns the configured timeout for AI provider requests, in seconds. */
    private function timeout(): int
    {
        return max(5, (int) config('services.study.tutor.timeout', 30));
    }

    /** Returns the notice shown to the user when the AI tutor is unavailable and the answer comes from local lesson material. */
    private function offlineNotice(): string
    {
        return 'The AI tutor is unavailable right now, so this answer comes from the lesson and its resources.';
    }
}
