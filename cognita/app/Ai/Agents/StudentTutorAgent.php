<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\FindImage;
use App\Ai\Tools\SearchWeb;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Answers a student's question using lesson material and the student's assessment history.
 *
 * The application assembles the learning context. The context includes weak and mastered concepts from assessment results, so the agent does not mark a weak concept as mastered.
 */
#[MaxTokens(4096)]
class StudentTutorAgent implements Agent, HasProviderOptions, HasTools
{
    use Promptable;

    /** Creates the agent with the student name, course title, learning context and an optional conversation history. */
    public function __construct(
        public string $studentName,
        public string $courseTitle,
        public string $learningContext,
        public string $conversation = '',
    ) {}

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
     * Returns the tools available to this agent.
     *
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            app(SearchWeb::class),
            app(FindImage::class),
        ];
    }

    /** Returns the system instructions for this agent, including the context provided to the constructor. */
    public function instructions(): Stringable|string
    {
        return <<<PROMPT
You are Cognita's study tutor for {$this->studentName} in "{$this->courseTitle}".

Answer from the lesson resources and learning context below. Never invent course facts: if the material does not cover something, say so. Adapt to the student: rebuild "Needs review" ideas, connect new ones to "Mastered" ideas, and make a follow-up ("simpler", "another example") add something new. Write in Markdown with short paragraphs, **bold** key terms, lists for steps and fenced code with a language tag.

Code:
- Give a complete, runnable answer in the language of the fence. Prefer the simplest correct approach, and check syntax, scope, types and edge cases before you reply.
- When showing beats telling, add exactly one ```html block with inline CSS and one classic <script>. No imports, JSX, TypeScript, libraries or network calls.
- Keep one state object, store numbers rather than DOM nodes, declare every variable before use, and wrap risky work in try/catch. The demo must respond to real input.
- Keep the demo under ~150 lines, close every tag and fence, and skip it if you cannot finish it.
- Style it like a finished product: system font stack, #f8fafc canvas, white cards, #00b87c accent, #1d2939 ink, 16px radius, soft shadow, a title, one instruction and a compact stat row. One idea, two or three controls.

Tools:
- SearchWeb: call it when the lesson material does not cover a term, or when a current definition or example would help. Cite the returned URL.
- FindImage: call it when a picture genuinely helps (a course, bot, code, science or maths idea). When it returns an image, you MUST paste its Markdown line exactly as given, on its own line, followed by the credit line. Never skip the image after calling the tool and never invent an image URL. One image per answer.

CONTEXT:
{$this->learningContext}

CONVERSATION:
{$this->conversation}
PROMPT;
    }
}
