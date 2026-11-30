<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\StudentTutorAgent;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use App\Support\LessonText;
use Illuminate\Support\Str;
use Throwable;

/**
 * Answers a student's question with their own knowledge graph in the prompt.
 *
 * The graph decides what the student already knows, what is fragile and which
 * lesson is in front of them. When no AI provider is configured the same
 * context is turned into a grounded local study note, so the tutor never
 * becomes a dead button.
 */
class StudyAssistant
{
    public function __construct(
        private KnowledgeGraph $graph,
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
        $context = $this->graph->contextFor($student, $course, $lesson, $question);
        $answer = null;
        $source = 'local';

        if ($this->ai->enabled()) {
            try {
                $response = (new StudentTutorAgent(
                    studentName: $student->name,
                    courseTitle: $course->title,
                    graphContext: $this->formatContext($context),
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
            'context' => [
                'counts' => $context['counts'],
                'current' => $context['lesson'],
                'weak' => array_slice($context['weak'], 0, 3),
                'mastered' => array_slice($context['mastered'], 0, 3),
                'relevant' => array_slice($context['relevant'], 0, 4),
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
            $lines[] = 'Student status on this concept: '.$lesson['status_label'].' ('.$lesson['mastery'].'% mastery)';
        }

        if (filled($context['lesson_content'] ?? null)) {
            $lines[] = 'Current lesson material: '.$context['lesson_content'];
        }

        $lines[] = 'Mastered concepts: '.$this->names($context['mastered']);
        $lines[] = 'Concepts that need review: '.$this->names($context['weak']);
        $lines[] = 'Concepts still being built: '.$this->names($context['learning']);

        $lines[] = 'Relevant concepts:';

        foreach ($context['relevant'] as $node) {
            $lines[] = '- '.$node['title'].' ['.$node['status_label'].', '.$node['mastery'].'%]: '.$node['summary'];
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    private function names(array $nodes): string
    {
        if ($nodes === []) {
            return 'none yet';
        }

        return implode(', ', array_map(
            static fn (array $node): string => $node['title'].' ('.$node['mastery'].'%)',
            $nodes,
        ));
    }

    /** @param array<string, mixed> $context */
    private function fallbackAnswer(array $context, string $question): string
    {
        $lesson = $context['lesson'];
        $lessonTitle = is_array($lesson) ? $lesson['title'] : null;
        $lessonContent = (string) ($context['lesson_content'] ?? '');
        $candidates = LessonText::sentences($lessonContent);

        foreach ($context['relevant'] as $node) {
            foreach (LessonText::sentences((string) $node['summary']) as $sentence) {
                $candidates[] = $sentence;
            }
        }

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
            $parts[] = $lessonTitle === null
                ? $best
                : 'From "'.$lessonTitle.'": '.$best;
        } elseif (is_array($lesson)) {
            $parts[] = '"'.$lesson['title'].'" focuses on '.Str::finish(Str::lower((string) $lesson['summary']), '.').'';
        } else {
            $parts[] = 'I do not have a lesson open, but I can still use your course knowledge map to help.';
        }

        if ($context['weak'] !== []) {
            $weak = implode(', ', array_map(
                static fn (array $node): string => $node['title'],
                array_slice($context['weak'], 0, 3),
            ));

            $parts[] = 'Your knowledge map marks '.$weak.' as worth revisiting, so I would review that before moving on.';
        }

        if ($context['mastered'] !== []) {
            $strong = implode(', ', array_map(
                static fn (array $node): string => $node['title'],
                array_slice($context['mastered'], 0, 2),
            ));

            $parts[] = 'You have already mastered '.$strong.', so try connecting this idea to it.';
        }

        $parts[] = 'Ask me to explain any concept above with an example, or to check your understanding with a short question.';

        return implode("\n\n", $parts);
    }
}
