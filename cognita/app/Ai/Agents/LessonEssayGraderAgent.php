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
 * Grades essay answers for a lesson assessment.
 *
 * The agent receives the same lesson outline used to write the questions. Feedback is based on that lesson material.
 */
#[Strict]
#[MaxTokens(1200)]
class LessonEssayGraderAgent implements Agent, HasProviderOptions, HasStructuredOutput
{
    use Promptable;

    /**
     * Creates the grader for a lesson with its outline and the essay answers to grade.
     *
     * @param  array<string, mixed>  $outline
     * @param  list<array{prompt: string, model_answer: string, key_points: list<string>, answer: string}>  $essays
     */
    public function __construct(
        public Lesson $lesson,
        public array $outline,
        public array $essays,
    ) {}

    /** Returns the system instructions for this agent, including the context provided to the constructor. */
    public function instructions(): Stringable|string
    {
        $material = json_encode($this->outline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $essays = json_encode($this->essays, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
You grade the essay answers for one lesson on Cognita.

Lesson: {$this->lesson->title}

For each essay below, decide whether the student's answer demonstrates the model answer and its key points. Be reasonably lenient with wording and grammar: mark an answer correct when it communicates the main idea, even if it is not perfect. Mark an answer incorrect when it is empty, off-topic, or misses the main idea.

Return exactly one result per essay, in the same order:
- correct: true when the answer demonstrates the main idea.
- feedback: one or two sentences of specific, encouraging feedback.

LESSON OUTLINE:
{$material}

ESSAYS:
{$essays}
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
     * Returns the structured output schema for the grading results.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'results' => $schema->array()
                ->items($schema->object(fn (JsonSchema $schema): array => [
                    'correct' => $schema->boolean()->required(),
                    'feedback' => $schema->string()->required(),
                ]))
                ->required(),
        ];
    }
}
