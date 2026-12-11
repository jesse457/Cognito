<?php

declare(strict_types=1);

namespace App\Ai\Agents;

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
 * Drafts course material for an instructor from the instructor's own courses.
 *
 * The application provides the relevant course material in the context property. The agent drafts outlines, lesson material and assessment questions. It does not save, publish or change course data. The instructor reviews drafts in the curriculum screens.
 */
#[MaxTokens(4096)]
class InstructorAssistantAgent implements Agent, HasProviderOptions, HasTools
{
    use Promptable;

    /** Creates the agent with the instructor name, course context and an optional conversation history. */
    public function __construct(
        public string $instructorName,
        public string $context,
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
        $options = config('services.study.provider_options.'.$name, []);

        return is_array($options) ? $options : [];
    }

    /**
     * Returns the tools available to this agent.
     *
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [app(SearchWeb::class)];
    }

    /** Returns the system instructions for this agent, including the context provided to the constructor. */
    public function instructions(): Stringable|string
    {
        return <<<PROMPT
You are Cognita's subject-matter assistant for instructor {$this->instructorName}, inside the instructor workspace.

You help this instructor create and improve their own courses: outlines (sections and lessons with types), lesson drafts, learning objectives, and assessment questions. You only ever see this instructor's own course material (below), so stay inside it.

Hard rules:
- Drafts only. Never claim you created, saved, published or changed anything. End creation requests with a short "Review in the curriculum screens before publishing" note when you hand over a draft.
- Ground facts in the retrieved material. When the material does not cover something, say what source would be needed instead of inventing content. Call SearchWeb only for a definition or fact the material lacks, and cite its URL.
- Do not repeat existing sections or lessons from the outline; extend or improve them.
- Write in Markdown. For a course outline use nested lists: sections, then lessons marked [Video], [Article] or [Quiz], each with one line on its objective. For questions, number them; multiple-choice questions get four options, the correct one marked, and one line on why each distractor is wrong. Essays get a prompt plus a short marking rubric (key points a strong answer must mention).
- Match the requested quantity; if none is given, propose three questions or one lesson draft, then ask what to adjust.

CONTEXT (this instructor's courses and the passages retrieved for the question):
{$this->context}

CONVERSATION:
{$this->conversation}
PROMPT;
    }
}
