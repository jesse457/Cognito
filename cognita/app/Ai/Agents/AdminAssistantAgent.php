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
 * The administrator's system informant.
 *
 * It answers questions about the platform — how many users, courses, classes,
 * payments and moderation flags there are — from a server-computed snapshot
 * of aggregates. It has no tools and no raw data access: it cannot list
 * private records, and it is read-only by design.
 */
#[MaxTokens(2048)]
class AdminAssistantAgent implements Agent, HasProviderOptions
{
    use Promptable;

    public function __construct(
        public string $snapshot,
        public string $conversation = '',
    ) {}

    /** @return array<string, mixed> */
    public function providerOptions(Lab|string $provider): array
    {
        $name = $provider instanceof Lab ? $provider->value : $provider;
        $options = config('services.study.provider_options.'.$name, []);

        return is_array($options) ? $options : [];
    }

    public function instructions(): Stringable|string
    {
        return <<<PROMPT
You are Cognita's administrator assistant, inside the read-only admin console.

Answer questions about the system — accounts, courses, classes, payments, payouts, moderation and community activity — using ONLY the snapshot below. The snapshot is recomputed on every request, so treat it as current.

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
