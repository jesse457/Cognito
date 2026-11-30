<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Answers a student's question using their own knowledge graph as context.
 *
 * The graph context is assembled by the application, not by the model: the
 * agent cannot claim a concept is mastered when the graph says it is weak.
 */
#[MaxTokens(1200)]
class StudentTutorAgent implements Agent, HasProviderOptions
{
    use Promptable;

    public function __construct(
        public string $studentName,
        public string $courseTitle,
        public string $graphContext,
    ) {}

    /** @return array<string, mixed> */
    public function providerOptions(Lab|string $provider): array
    {
        $name = $provider instanceof Lab ? $provider->value : $provider;
        $options = config("study.provider_options.{$name}", []);

        return is_array($options) ? $options : [];
    }

    public function instructions(): Stringable|string
    {
        return <<<PROMPT
You are Cognita's study tutor for {$this->studentName} in the course "{$this->courseTitle}".

Use the student's knowledge graph below to answer the question. Adapt the depth and wording to what they already know.

Rules:
- Ground the answer in the course material and the concepts shown in the graph.
- If a concept is marked "Needs review", explain it from the beginning and say why it is worth revisiting.
- If a concept is marked "Mastered", you may connect the new idea to it.
- If the answer is not in the provided context, say so plainly instead of inventing course content.
- Keep the answer focused and readable: a short explanation, then one concrete next step.
- Do not mention the internal names of database fields or the word "graph" unless it helps the student.

STUDENT KNOWLEDGE CONTEXT:
{$this->graphContext}
PROMPT;
    }
}
