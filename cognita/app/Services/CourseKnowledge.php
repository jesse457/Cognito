<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Support\LessonText;
use Illuminate\Support\Collection;

/**
 * Retrieves lesson material from a fixed set of courses for the role assistants.
 *
 * The caller provides the courses to search. This service does not add other courses. Each lesson is searched with {@see LessonResources}, using the lesson body and attached files. Passages from all lessons are then ranked against the question.
 */
class CourseKnowledge
{
    /** Creates the service with the lesson resources service. */
    public function __construct(private LessonResources $resources) {}

    /**
     * Returns the most relevant passages for a question from the given courses. Reads lesson content and attached files through LessonResources.
     *
     * @param  Collection<int, Course>  $courses
     * @param  list<array{role: string, text: string}>  $history
     * @return list<array{source: string, text: string, kind: string}>
     */
    public function retrieve(Collection $courses, string $question, array $history = []): array
    {
        $maxLessons = max(1, (int) config('services.study.assistant.max_lessons', 60));
        $passages = [];
        $lessons = 0;

        foreach ($courses as $course) {
            foreach ($course->sections as $section) {
                foreach ($section->lessons as $lesson) {
                    if ($lessons >= $maxLessons) {
                        break 3;
                    }

                    $lessons++;

                    $retrieved = $this->resources->retrieve($lesson, $question, $history);

                    foreach ($retrieved['passages'] as $passage) {
                        $passages[] = [
                            'source' => $course->title.' · '.$passage['source'],
                            'text' => $passage['text'],
                            'kind' => $passage['kind'],
                        ];
                    }
                }
            }

            if ($lessons >= $maxLessons) {
                break;
            }
        }

        return $this->rank($passages, $question);
    }

    /**
     * Returns a compact outline of the given courses, including titles, sections, lesson types and lesson statuses. The outline is used as context for the AI model.
     *
     * @param  Collection<int, Course>  $courses
     */
    public function outline(Collection $courses): string
    {
        $lines = [];

        foreach ($courses as $course) {
            $lines[] = 'Course: '.$course->title.' ('.$course->status->label().')';

            foreach ($course->sections as $section) {
                $lines[] = '  Section: '.$section->title;

                foreach ($section->lessons as $lesson) {
                    $lines[] = '    - ['.$lesson->type->label().'] '.$lesson->title.' ('.$lesson->status->label().')';
                }
            }
        }

        return $lines === [] ? 'No courses in scope.' : implode("\n", $lines);
    }

    /**
     * Returns all lessons from the given courses as a flat list.
     *
     * @param  Collection<int, Course>  $courses
     * @return list<Lesson>
     */
    public function lessons(Collection $courses): array
    {
        $lessons = [];

        foreach ($courses as $course) {
            foreach ($course->sections as $section) {
                foreach ($section->lessons as $lesson) {
                    $lessons[] = $lesson;
                }
            }
        }

        return $lessons;
    }

    /**
     * Ranks passages against a question by keyword matches and returns the highest ranked passages up to the configured limit.
     *
     * @param  list<array{source: string, text: string, kind: string}>  $passages
     * @return list<array{source: string, text: string, kind: string}>
     */
    private function rank(array $passages, string $question): array
    {
        if ($passages === []) {
            return [];
        }

        $terms = LessonText::keywords($question, 20);
        $scored = [];

        foreach ($passages as $index => $passage) {
            $text = mb_strtolower($passage['text']);
            $score = 0;

            foreach ($terms as $term) {
                if (str_contains($text, $term)) {
                    $score += 2;
                }
            }

            if ($terms === [] && $passage['kind'] === 'lesson') {
                $score += 1;
            }

            $scored[] = ['score' => $score, 'index' => $index, 'passage' => $passage];
        }

        usort($scored, static fn (array $left, array $right): int => [$right['score'], $left['index']] <=> [$left['score'], $right['index']]);

        $limit = max(1, (int) config('services.study.assistant.context_passages', 6));

        return array_values(array_map(
            static fn (array $row): array => $row['passage'],
            array_slice($scored, 0, $limit),
        ));
    }
}
