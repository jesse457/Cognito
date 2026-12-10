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
 * The instructor's subject-matter assistant.
 *
 * Scope is the courses this instructor owns. It drafts outlines, lesson
 * material and questions from that material ({@see CourseKnowledge}); drafts
 * are returned as text for the instructor to review in the curriculum
 * screens — this service never writes a course.
 */
class InstructorAssistant
{
    use AssistantPrompts;

    public function __construct(
        private LearningAi $ai,
        private CourseKnowledge $knowledge,
    ) {}

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{answer: string, source: 'ai'|'local', context: array<string, mixed>, notice: string|null}
     */
    public function answer(User $instructor, string $question, array $history = []): array
    {
        return $this->resolveFor($instructor, $question, $history);
    }

    /**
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

    /** @return Collection<int, Course> */
    public function ownedCourses(User $instructor): Collection
    {
        return $instructor->courses()
            ->with(['sections.lessons.materials'])
            ->orderBy('title')
            ->get();
    }

    /**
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
            $parts[] = '**Draft questions** (offline draft — review them in the lesson assessment screens before use):';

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
            $parts[] = '**Your current course structure** (ask me to draft changes against this):';
            $parts[] = $this->knowledge->outline($courses);
        } else {
            if ($passages !== []) {
                $passage = $passages[0];
                $parts[] = 'From your material in **'.$passage['source'].'**: '.$passage['text'];
            } else {
                $parts[] = 'Nothing in your courses matched that closely. Naming a course, section or lesson title will ground the draft better.';
            }

            $parts[] = 'I can turn this into a lesson draft, a revised outline, or assessment questions — say which you would like.';
        }

        $parts[] = 'Draft only — review and save it from the curriculum screens; nothing has been changed for you.';

        return implode("\n\n", $parts);
    }

    /**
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

    private function timeout(): int
    {
        return max(5, (int) config('services.study.tutor.timeout', 30));
    }
}
