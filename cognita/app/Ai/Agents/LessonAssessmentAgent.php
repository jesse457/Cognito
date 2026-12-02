<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Models\Lesson;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Strict;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Writes the short assessment that follows one lesson.
 *
 * The agent only sees this lesson's material, so every question is grounded in
 * what the student just read or watched.
 */
#[Strict]
#[MaxTokens(2000)]
class LessonAssessmentAgent implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    /** @param array<string, mixed> $outline */
    public function __construct(
        public Lesson $lesson,
        public array $outline,
        public int $questionCount,
    ) {}

    public function instructions(): Stringable|string
    {
        $material = json_encode($this->outline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
You write the check-for-understanding after a single lesson on Cognita.

Lesson: {$this->lesson->title}
Create exactly {$this->questionCount} multiple-choice questions that test whether the student understood this lesson.

Rules:
- Use only the material in the LESSON OUTLINE below.
- Give exactly four plausible options, with one clearly correct answer.
- Vary the position of the correct answer across the paper.
- Do not repeat a question or make two questions test the same sentence.
- The "concept" is a short label (two to five words) for the idea being tested.
- The explanation says why the correct answer is right, in one or two sentences.
- If the material is thin, ask about the lesson's main idea rather than inventing facts.

LESSON OUTLINE:
{$material}
PROMPT;
    }

    /** @return array<string, mixed> */
    public function providerOptions(Lab|string $provider): array
    {
        $name = $provider instanceof Lab ? $provider->value : $provider;
        $options = config("study.provider_options.{$name}", []);

        return is_array($options) ? $options : [];
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'questions' => $schema->array()
                ->items($schema->object(fn (JsonSchema $schema): array => [
                    'prompt' => $schema->string()->required(),
                    'options' => $schema->array()->items($schema->string())->required(),
                    'correct_index' => $schema->integer()->min(0)->max(3)->required(),
                    'concept' => $schema->string()->required(),
                    'explanation' => $schema->string()->required(),
                ]))
                ->required(),
        ];
    }
}
