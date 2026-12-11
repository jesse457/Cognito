<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\LessonAssessmentAgent;
use App\Enums\AssessmentQuestionType;
use App\Enums\LessonStatus;
use App\Models\Section;
use App\Support\LessonText;
use Illuminate\Support\Str;
use Throwable;

/**
 * Drafts assessment questions for a whole section.
 *
 * Questions are generated from the lessons in the section. The instructor reviews and edits the drafts before saving them. This service returns unsaved drafts only. Saving is handled by the section question controller. This service may call the AI provider over HTTP.
 */
class SectionQuestionGenerator
{
    /** Creates the generator with the learning AI service. */
    public function __construct(private LearningAi $ai) {}

    /**
     * Returns draft assessment questions for the section. Uses the AI provider if it is enabled and returns usable questions. Otherwise, returns local fallback drafts. Aborts with HTTP 422 if the section has no lesson. Reads lesson data from the database.
     *
     * @return list<array{type: string, prompt: string, options: list<string>, correct_index: int|null, concept: string, explanation: string|null, model_answer: string|null, key_points: list<string>|null}>
     */
    public function drafts(Section $section, int $count = 5): array
    {
        $section->loadMissing('lessons');
        $count = max(1, min(10, $count));

        $anchor = $section->lessons->firstWhere('status', LessonStatus::Published->value)
            ?? $section->lessons->first();

        abort_if($anchor === null, 422, 'Add a lesson to this section before generating questions.');

        $course = $section->course()->first();
        $outline = $this->combinedOutline($section, $course?->title ?? '');

        if ($this->ai->enabled()) {
            try {
                $response = (new LessonAssessmentAgent($anchor, $outline, $count, 0))->prompt(
                    'Write practice questions covering this whole section now.',
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->ai->timeout(),
                );

                $questions = $this->normalise($response['questions'] ?? []);

                if ($questions !== []) {
                    return $questions;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $this->fallback($section, $count);
    }

    /**
     * Returns an outline of the section and its lessons for use as AI context.
     *
     * @return array{section: string, lessons: list<array{title: string, summary: string, keywords: list<string>}>}
     */
    private function combinedOutline(Section $section, string $courseTitle): array
    {
        return [
            'section' => $section->title,
            'course' => $courseTitle,
            'lessons' => $section->lessons->map(static fn ($lesson): array => [
                'title' => $lesson->title,
                'summary' => LessonText::summary($lesson->content, $lesson->title),
                'keywords' => LessonText::keywords($lesson->title.' '.($lesson->content ?? ''), 6),
            ])->values()->all(),
        ];
    }

    /**
     * Keeps only usable questions from AI output. Multiple choice questions require four options.
     *
     * @return list<array{type: string, prompt: string, options: list<string>, correct_index: int|null, concept: string, explanation: string|null, model_answer: string|null, key_points: list<string>|null}>
     */
    private function normalise(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $questions = [];

        foreach ($raw as $item) {
            if (! is_array($item) || ! is_string($item['prompt'] ?? null)) {
                continue;
            }

            $type = ($item['type'] ?? AssessmentQuestionType::MultipleChoice->value) === AssessmentQuestionType::Essay->value
                ? AssessmentQuestionType::Essay->value
                : AssessmentQuestionType::MultipleChoice->value;

            $options = isset($item['options']) && is_array($item['options'])
                ? array_values(array_map(static fn (mixed $option): string => (string) $option, $item['options']))
                : [];

            if ($type === AssessmentQuestionType::MultipleChoice->value && count($options) < 4) {
                continue;
            }

            $correct = isset($item['correct_index']) && is_int($item['correct_index']) && $item['correct_index'] >= 0 && $item['correct_index'] < 4
                ? $item['correct_index']
                : null;

            $questions[] = [
                'type' => $type,
                'prompt' => trim($item['prompt']),
                'options' => $type === AssessmentQuestionType::Essay->value ? [] : array_slice($options, 0, 4),
                'correct_index' => $type === AssessmentQuestionType::Essay->value ? null : $correct,
                'concept' => is_string($item['concept'] ?? null) ? trim($item['concept']) : '',
                'explanation' => is_string($item['explanation'] ?? null) ? $item['explanation'] : null,
                'model_answer' => is_string($item['model_answer'] ?? null) ? $item['model_answer'] : null,
                'key_points' => isset($item['key_points']) && is_array($item['key_points'])
                    ? array_values(array_map(static fn (mixed $point): string => (string) $point, $item['key_points']))
                    : null,
            ];
        }

        return $questions;
    }

    /**
     * Returns deterministic local draft questions built from sentences in the section lessons. Used when no AI provider is configured or when AI output is unusable.
     *
     * @return list<array{type: string, prompt: string, options: list<string>, correct_index: int|null, concept: string, explanation: string|null, model_answer: string|null, key_points: list<string>|null}>
     */
    private function fallback(Section $section, int $count): array
    {
        $sentences = [];

        foreach ($section->lessons as $lesson) {
            foreach (LessonText::sentences(LessonText::plain($lesson->content ?? '')) as $sentence) {
                $sentence = trim($sentence);

                if (mb_strlen($sentence) >= 40) {
                    $sentences[] = ['lesson' => $lesson->title, 'text' => $sentence];
                }
            }
        }

        $questions = [];

        foreach (array_slice($sentences, 0, $count) as $index => $sentence) {
            $distractors = array_values(array_filter(
                array_map(static fn (array $other): string => $other['text'], $sentences),
                static fn (string $text): bool => $text !== $sentence['text'],
            ));

            $options = array_slice([$sentence['text'], ...$distractors], 0, 4);

            while (count($options) < 4) {
                $options[] = 'None of the above';
            }

            $questions[] = [
                'type' => AssessmentQuestionType::MultipleChoice->value,
                'prompt' => 'According to “'.$sentence['lesson'].'”, which statement is correct?',
                'options' => $options,
                'correct_index' => 0,
                'concept' => Str::limit($sentence['lesson'], 40),
                'explanation' => 'This is a draft. Review it before you save it.',
                'model_answer' => null,
                'key_points' => null,
            ];
        }

        return $questions;
    }
}
