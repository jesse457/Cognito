<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Models\Course;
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
 * Writes the final assessment from the course the student just finished.
 *
 * The agent is given only the published lesson outline, and every question is
 * required to name the lesson it came from, so the app can map a wrong answer
 * straight back to a concept in the student's knowledge graph.
 */
#[Strict]
#[MaxTokens(4000)]
class CourseAssessmentAgent implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  list<array<string, mixed>>  $outline
     */
    public function __construct(
        public Course $course,
        public array $outline,
        public int $questionCount,
    ) {}

    public function instructions(): Stringable|string
    {
        $material = json_encode($this->outline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
You write the final assessment for a self-paced course on Cognita.

Course: {$this->course->title}
Course description: {$this->course->description}

Create exactly {$this->questionCount} multiple-choice questions that test whether the student understands the course material.

Rules:
- Use only the material in the COURSE OUTLINE below.
- Every question must include the lesson_id of the lesson it comes from.
- Give exactly four plausible options, with one clearly correct answer.
- Vary the position of the correct answer across the paper.
- Do not repeat a question or make two questions test the same sentence.
- The "concept" is a short label (two to five words) for the idea being tested.
- The explanation says why the correct answer is right, in one or two sentences.
- If the outline is thin, ask about the lesson's main idea rather than inventing facts.

COURSE OUTLINE:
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
                    'lesson_id' => $schema->integer()->required(),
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
