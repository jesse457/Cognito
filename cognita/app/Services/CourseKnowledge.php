<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Support\LessonText;
use Illuminate\Support\Collection;

/**
 * Retrieval over a fixed set of courses: the RAG half of every role assistant.
 *
 * The caller decides the scope — a student's enrolled courses, or the courses
 * an instructor owns — and this service never widens it. Each lesson is
 * searched with {@see LessonResources} (body text plus attached files), then
 * the passages from all lessons are re-ranked against the question so a
 * multi-course assistant still answers from the most relevant material.
 */
class CourseKnowledge
{
    public function __construct(private LessonResources $resources) {}

    /**
     * The most relevant passages for a question, across the given courses.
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
     * A compact outline of the courses: titles, structure and lesson types.
     * Sent to the model so it can plan against what already exists instead of
     * proposing duplicates.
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
     * Lessons of the given courses, for callers that need a flat list.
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
