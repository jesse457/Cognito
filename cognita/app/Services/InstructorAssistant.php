<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\InstructorAssistantAgent;
use App\Models\Course;
use App\Models\User;
use App\Services\Concerns\AssistantPrompts;
use App\Support\LessonText;
use Generator;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Provides the instructor assistant for courses owned by the instructor.
 *
 * The assistant drafts outlines, lesson material and assessment questions from the instructor's own courses using {@see CourseKnowledge}. Drafts are returned as text for review in the curriculum screens. This service does not write course data.
 */
class InstructorAssistant
{
    use AssistantPrompts;

    /** Creates the assistant with the learning AI service and the course knowledge service. */
    public function __construct(
        private LearningAi $ai,
        private CourseKnowledge $knowledge,
    ) {}

    /**
     * Answers an instructor question. Uses the AI provider if it is enabled and available. Otherwise, returns a local draft from material retrieved from the instructor's courses. Reads course data from the database and files through CourseKnowledge.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{answer: string, source: 'ai'|'local', context: array<string, mixed>, notice: string|null}
     */
    public function answer(User $instructor, string $question, array $history = []): array
    {
        return $this->resolveFor($instructor, $question, $history);
    }

    /**
     * Streams an answer to an instructor question as a sequence of events. The events have the types start, delta, notice and done.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return Generator<int, array<string, mixed>>
     */
    public function streamFor(User $instructor, string $question, array $history = []): Generator
    {
        yield ['type' => 'start'];

        $result = $this->resolveFor($instructor, $question, $history);

        foreach (str_split($result['answer'], 160) as $chunk) {
            yield ['type' => 'delta', 'text' => $chunk];
        }

        if ($result['notice'] !== null) {
            yield ['type' => 'notice', 'message' => $result['notice']];
        }

        yield ['type' => 'done', 'source' => $result['source'], 'context' => $result['context']];
    }

    /**
     * Returns the courses owned by the instructor, with their sections, lessons and materials loaded. This method reads from the database.
     *
     * @return Collection<int, Course>
     */
    public function ownedCourses(User $instructor): Collection
    {
        return $instructor->courses()
            ->with(['sections.lessons.materials'])
            ->orderBy('title')
            ->get();
    }

    /**
     * Resolves an answer for an instructor question. Retrieves material from the instructor's courses. Calls the AI provider over HTTP if it is enabled. If the provider is unavailable or returns no answer, returns a local draft.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{answer: string, source: 'ai'|'local', context: array<string, mixed>, notice: string|null}
     */
    private function resolveFor(User $instructor, string $question, array $history = []): array
    {
        $courses = $this->ownedCourses($instructor);
        $passages = $this->knowledge->retrieve($courses, $question, $history);
        $context = $this->viewContext($courses, $passages);

        $answer = null;
        $notice = null;

        if ($this->ai->enabled()) {
            try {
                $response = (new InstructorAssistantAgent(
                    instructorName: $instructor->name,
                    context: $this->formatContext($courses, $passages),
                    conversation: $this->conversationText($history),
                ))->prompt(
                    $question,
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->timeout(),
                );

                if (trim((string) $response) !== '') {
                    $answer = trim((string) $response);
                }
            } catch (Throwable $exception) {
                report($exception);
                $notice = $this->offlineNotice();
            }
        }

        if ($answer === null) {
            $answer = $this->fallbackAnswer($question, $courses, $passages);

            if ($this->ai->enabled() && $notice === null) {
                $notice = $this->offlineNotice();
            }

            return ['answer' => $answer, 'source' => 'local', 'context' => $context, 'notice' => $notice];
        }

        return ['answer' => $answer, 'source' => 'ai', 'context' => $context, 'notice' => $notice];
    }

    /**
     * Formats the course outline and retrieved passages as context for the AI model.
     *
     * @param  Collection<int, Course>  $courses
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     */
    private function formatContext(Collection $courses, array $passages): string
    {
        $lines = ['Your courses (outline):', $this->knowledge->outline($courses)];

        if ($passages !== []) {
            $lines[] = 'Retrieved passages from your courses:';

            foreach ($passages as $index => $passage) {
                $lines[] = '['.($index + 1).'] '.$passage['source'].': '.$passage['text'];
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Returns a local draft answer without calling the AI provider.
     *
     * @param  Collection<int, Course>  $courses
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     */
    private function fallbackAnswer(string $question, Collection $courses, array $passages): string
    {
        if ($courses->isEmpty()) {
            return "You do not have any courses yet, so there is no material in scope to draft from.\n\nCreate a course draft in **My courses** first, add sections and lesson text, then ask me to outline, draft lessons or write questions against it.";
        }

        $text = mb_strtolower($question);
        $wantsQuestions = (bool) preg_match('/question|quiz|exam|test|assess/', $text);
        $wantsOutline = (bool) preg_match('/outline|course|section|structure|syllabus/', $text);
        $parts = [];

        if ($wantsQuestions) {
            $parts[] = '**Draft questions** (offline draft. Review them in the lesson assessment screens before use):';

            if ($passages === []) {
                $parts[] = 'No lesson material matched that request yet. Add lesson text or a file to one of your lessons, then ask again so the questions stay grounded in your material.';
            } else {
                $number = 1;

                foreach ($passages as $passage) {
                    foreach (LessonText::keywords($passage['text'], 2) as $term) {
                        $parts[] = $number++.'. In '.$passage['source'].', explain what **'.$term.'** means and give one example. (Short-answer draft: mark against the passage above.)';
                    }
                }
            }
        } elseif ($wantsOutline) {
            $parts[] = '**Your current course structure**. Ask me to draft changes against this structure.';
            $parts[] = $this->knowledge->outline($courses);
        } else {
            if ($passages !== []) {
                $passage = $passages[0];
                $parts[] = 'From your material in **'.$passage['source'].'**: '.$passage['text'];
            } else {
                $parts[] = 'Nothing in your courses matched that closely. Naming a course, section or lesson title will ground the draft better.';
            }

            $parts[] = 'I can turn this into a lesson draft, a revised outline, or assessment questions. Please say which you would like.';
        }

        $parts[] = 'This is a draft only. Review it and save it from the curriculum screens. Nothing has been changed for you.';

        return implode("\n\n", $parts);
    }

    /**
     * Returns course and resource data for display with the assistant answer.
     *
     * @param  Collection<int, Course>  $courses
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     * @return array<string, mixed>
     */
    private function viewContext(Collection $courses, array $passages): array
    {
        return [
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'status' => $course->status->value,
                'lessons' => $course->sections->sum(fn ($section): int => $section->lessons->count()),
            ])->values()->all(),
            'resources' => array_values(array_unique(array_column($passages, 'source'))),
        ];
    }

    /** Returns the configured timeout for AI provider requests, in seconds. */
    private function timeout(): int
    {
        return max(5, (int) config('services.study.tutor.timeout', 30));
    }
}
