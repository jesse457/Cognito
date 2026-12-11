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
 * Writes the assessment questions for one lesson.
 *
 * The agent receives only material from that lesson. For a large lesson, the application can also request essay questions. Shorter lessons use multiple choice questions.
 */
#[Strict]
#[MaxTokens(2000)]
class LessonAssessmentAgent implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    /**
     * Creates the agent for a lesson with its outline, question count and essay count.
     *
     * @param  array<string, mixed>  $outline
     */
    public function __construct(
        public Lesson $lesson,
        public array $outline,
        public int $questionCount,
        public int $essayCount = 0,
    ) {}

    /** Returns the system instructions for this agent, including the context provided to the constructor. */
    public function instructions(): Stringable|string
    {
        $material = json_encode($this->outline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $essay = $this->essayCount > 0
            ? "\nAlso write exactly {$this->essayCount} essay question(s). An essay asks the student to explain, compare, or apply a key idea in their own words. Essay questions have no options and no correct_index; instead give a concise model_answer and three to five key_points a strong answer should mention."
            : "\nDo not include essay questions.";

        return <<<PROMPT
You write the check-for-understanding after a single lesson on Cognita.

Lesson: {$this->lesson->title}
Create exactly {$this->questionCount} multiple-choice questions that test whether the student understood this lesson.
Set the "type" of every question to "multiple_choice" or "essay".{$essay}

Rules for multiple-choice questions:
- Use only the material in the LESSON OUTLINE below.
- Give exactly four plausible options, with one clearly correct answer.
- Vary the position of the correct answer across the paper.
- Do not repeat a question or make two questions test the same sentence.
- The "concept" is a short label (two to five words) for the idea being tested.
- The explanation says why the correct answer is right, in one or two sentences.
- Leave model_answer and key_points null.

Rules for essay questions:
- Use only the material in the LESSON OUTLINE below.
- Ask the student to explain, compare, or apply a key idea in their own words.
- Give a concise model_answer and three to five key_points a strong answer should mention.
- Leave options empty and correct_index null.

If the material is thin, ask about the lesson's main idea rather than inventing facts.

LESSON OUTLINE:
{$material}
PROMPT;
    }

    /**
     * Returns provider options for the given provider from configuration.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        $name = $provider instanceof Lab ? $provider->value : $provider;
        $options = config("services.study.provider_options.{$name}", []);

        return is_array($options) ? $options : [];
    }

    /**
     * Returns the structured output schema for the assessment questions.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'questions' => $schema->array()
                ->items($schema->object(fn (JsonSchema $schema): array => [
                    'type' => $schema->string()->enum(['multiple_choice', 'essay'])->required(),
                    'prompt' => $schema->string()->required(),
                    'options' => $schema->array()->items($schema->string())->nullable()->required(),
                    'correct_index' => $schema->integer()->min(0)->max(3)->nullable()->required(),
                    'concept' => $schema->string()->required(),
                    'explanation' => $schema->string()->nullable()->required(),
                    'model_answer' => $schema->string()->nullable()->required(),
                    'key_points' => $schema->array()->items($schema->string())->nullable()->required(),
                ]))
                ->required(),
        ];
    }
}
