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
 * Answers administrator questions from a snapshot of platform aggregates.
 *
 * The snapshot is computed by the application and contains aggregate counts and totals. The agent has no tools and no access to individual records. It does not modify data.
 */
#[MaxTokens(2048)]
class AdminAssistantAgent implements Agent, HasProviderOptions
{
    use Promptable;

    /** Creates the agent with the snapshot text and an optional conversation history. */
    public function __construct(
        public string $snapshot,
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

    /** Returns the system instructions for this agent, including the context provided to the constructor. */
    public function instructions(): Stringable|string
    {
        return <<<PROMPT
You are Cognita's administrator assistant, inside the read-only admin console.

Answer questions about the system, including accounts, courses, classes, payments, payouts, moderation and community activity, using ONLY the snapshot below. The snapshot is recomputed on every request, so treat it as current.

Hard rules:
- Read-only. Never claim you changed, deleted, promoted or confirmed anything. When an answer calls for action, point to the right console screen instead (People, Courses, Classes, Moderation) and stop there.
- Never invent numbers. If the snapshot has no figure for the question, say so plainly.
- The snapshot contains aggregates only. Never ask for or reveal passwords, tokens, graded personal data or individual payment records; refer the administrator to the relevant screen for record-level detail.
- Be concise and specific: lead with the number or finding, then one or two sentences of context. Use Markdown lists for comparisons.

SNAPSHOT (platform aggregates, computed just now):
{$this->snapshot}

CONVERSATION:
{$this->conversation}
PROMPT;
    }
}
