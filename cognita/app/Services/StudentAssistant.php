<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\StudentTutorAgent;
use App\Models\Course;
use App\Models\StudentWeakness;
use App\Models\User;
use App\Services\Concerns\AssistantPrompts;
use Generator;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Provides the student assistant across all courses in which the student is enrolled.
 *
 * Passages are retrieved from enrolled courses with {@see CourseKnowledge}. Weak and mastered concepts come from the student's assessment history. Questions about one lesson are handled by the per-lesson tutor in {@see StudyAssistant}.
 */
class StudentAssistant
{
    use AssistantPrompts;

    /** Creates the assistant with the learning AI service and the course knowledge service. */
    public function __construct(
        private LearningAi $ai,
        private CourseKnowledge $knowledge,
    ) {}

    /**
     * Answers a student question using enrolled course material. Uses the AI provider if it is enabled and available. Otherwise, returns a local answer from retrieved passages and assessment history. Reads enrollments and weakness records from the database and lesson material through CourseKnowledge.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{answer: string, source: 'ai'|'local', context: array<string, mixed>, notice: string|null}
     */
    public function answer(User $student, string $question, array $history = []): array
    {
        return $this->resolveFor($student, $question, $history);
    }

    /**
     * Streams an answer to a student question as a sequence of events. The events have the types start, delta, notice and done.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return Generator<int, array<string, mixed>>
     */
    public function streamFor(User $student, string $question, array $history = []): Generator
    {
        yield ['type' => 'start'];

        $result = $this->resolveFor($student, $question, $history);

        foreach (str_split($result['answer'], 160) as $chunk) {
            yield ['type' => 'delta', 'text' => $chunk];
        }

        if ($result['notice'] !== null) {
            yield ['type' => 'notice', 'message' => $result['notice']];
        }

        yield ['type' => 'done', 'source' => $result['source'], 'context' => $result['context']];
    }

    /**
     * Resolves an answer for a student question. Retrieves material from enrolled courses. Calls the AI provider over HTTP if it is enabled. If the provider is unavailable or returns no answer, returns a local answer.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{answer: string, source: 'ai'|'local', context: array<string, mixed>, notice: string|null}
     */
    private function resolveFor(User $student, string $question, array $history = []): array
    {
        $courses = $this->enrolledCourses($student);
        $passages = $this->knowledge->retrieve($courses, $question, $history);
        [$weak, $mastered] = $this->weaknesses($student);
        $context = $this->viewContext($courses, $passages, $weak, $mastered);

        $answer = null;
        $notice = null;

        if ($this->ai->enabled()) {
            try {
                $response = (new StudentTutorAgent(
                    studentName: $student->name,
                    courseTitle: $courses->isEmpty() ? 'your courses' : implode(', ', $courses->pluck('title')->all()),
                    learningContext: $this->formatContext($courses, $passages, $weak, $mastered),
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
            $answer = $this->fallbackAnswer($question, $passages, $weak, $mastered, $courses);

            if ($this->ai->enabled() && $notice === null) {
                $notice = $this->offlineNotice();
            }

            return ['answer' => $answer, 'source' => 'local', 'context' => $context, 'notice' => $notice];
        }

        return ['answer' => $answer, 'source' => 'ai', 'context' => $context, 'notice' => $notice];
    }

    /**
     * Returns the courses in which the student is enrolled, with sections, lessons and materials loaded. This method reads from the database.
     *
     * @return Collection<int, Course>
     */
    public function enrolledCourses(User $student): Collection
    {
        return Course::query()
            ->whereHas('enrollments', fn ($query) => $query->where('student_id', $student->getKey()))
            ->with(['sections.lessons.materials'])
            ->orderBy('title')
            ->get();
    }

    /**
     * Returns weak concepts and mastered concepts from the student's assessment history. Concepts with mastery below 70 are weak. Concepts with mastery of 70 or more are mastered. This method reads from the database.
     *
     * @return array{0: list<array{concept: string, mastery: int}>, 1: list<array{concept: string, mastery: int}>}
     */
    private function weaknesses(User $student): array
    {
        $rows = StudentWeakness::query()
            ->where('user_id', $student->getKey())
            ->orderBy('mastery')
            ->orderByDesc('last_assessed_at')
            ->limit(12)
            ->get();

        $map = fn (StudentWeakness $row): array => [
            'concept' => $row->concept,
            'mastery' => (int) $row->mastery,
        ];

        return [
            $rows->where('mastery', '<', 70)->map($map)->values()->all(),
            $rows->where('mastery', '>=', 70)->map($map)->values()->all(),
        ];
    }

    /**
     * Formats enrolled courses, retrieved passages and concept lists as context for the AI model.
     *
     * @param  Collection<int, Course>  $courses
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     * @param  list<array{concept: string, mastery: int}>  $weak
     * @param  list<array{concept: string, mastery: int}>  $mastered
     */
    private function formatContext(Collection $courses, array $passages, array $weak, array $mastered): string
    {
        $lines = [
            'Enrolled courses:',
            $this->knowledge->outline($courses),
        ];

        if ($passages !== []) {
            $lines[] = 'Retrieved passages from the enrolled courses:';

            foreach ($passages as $index => $passage) {
                $lines[] = '['.($index + 1).'] '.$passage['source'].': '.$passage['text'];
            }
        }

        $lines[] = 'Concepts mastered: '.$this->names($mastered);
        $lines[] = 'Concepts that need review: '.$this->names($weak);

        return implode("\n", $lines);
    }

    /**
     * Returns a local answer without calling the AI provider. Uses the first retrieved passage if one exists, and otherwise reports that no course material matched closely.
     *
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     * @param  list<array{concept: string, mastery: int}>  $weak
     * @param  list<array{concept: string, mastery: int}>  $mastered
     * @param  Collection<int, Course>  $courses
     */
    private function fallbackAnswer(string $question, array $passages, array $weak, array $mastered, Collection $courses): string
    {
        $parts = [];

        if ($courses->isEmpty()) {
            $parts[] = 'You are not enrolled in any course yet, so there is no course material in scope for me to answer from.';
        } elseif ($passages !== []) {
            $passage = $passages[0];
            $parts[] = 'From **'.$passage['source'].'**: '.$passage['text'];
        } else {
            $titles = implode(', ', $courses->pluck('title')->all());
            $parts[] = 'Your enrolled courses are '.$titles.', but nothing in them matches that question closely. Try naming the lesson or topic.';
        }

        if ($weak !== []) {
            $names = implode(', ', array_map(static fn (array $row): string => $row['concept'].' ('.$row['mastery'].'%)', array_slice($weak, 0, 3)));
            $parts[] = 'Worth revisiting first: **'.$names.'**. Your assessment history marks these as needing review.';
        }

        if ($mastered !== [] && $passages === []) {
            $names = implode(', ', array_map(static fn (array $row): string => $row['concept'], array_slice($mastered, 0, 2)));
            $parts[] = 'You have already shown strength in '.$names.', so try connecting this question to that.';
        }

        $parts[] = 'Ask me to explain it more simply, give an example, or quiz you on it.';

        return implode("\n\n", $parts);
    }

    /**
     * Returns course, concept and resource data for display with the assistant answer.
     *
     * @param  Collection<int, Course>  $courses
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     * @param  list<array{concept: string, mastery: int}>  $weak
     * @param  list<array{concept: string, mastery: int}>  $mastered
     * @return array<string, mixed>
     */
    private function viewContext(Collection $courses, array $passages, array $weak, array $mastered): array
    {
        return [
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
            ])->values()->all(),
            'weak' => array_slice($weak, 0, 3),
            'mastered' => array_slice($mastered, 0, 3),
            'resources' => array_values(array_unique(array_column($passages, 'source'))),
        ];
    }

    /**
     * Formats concept rows as a comma-separated list with mastery percentages. Returns a statement that no concepts are recorded yet if the list is empty.
     *
     * @param  list<array{concept: string, mastery: int}>  $rows
     */
    private function names(array $rows): string
    {
        return $rows === []
            ? 'none yet'
            : implode(', ', array_map(static fn (array $row): string => $row['concept'].' ('.$row['mastery'].'%)', $rows));
    }

    /** Returns the configured timeout for AI provider requests, in seconds. */
    private function timeout(): int
    {
        return max(5, (int) config('services.study.tutor.timeout', 30));
    }
}
