<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use Illuminate\Support\Str;

/**
 * Small shared helpers for the role assistant services: rendering the
 * conversation for the model and labelling answers produced without a
 * provider.
 */
trait AssistantPrompts
{
    /** @param  list<array{role: string, text: string}>  $history */
    protected function conversationText(array $history): string
    {
        if ($history === []) {
            return 'No earlier turns.';
        }

        $lines = [];

        foreach (array_slice($history, -8) as $message) {
            $speaker = in_array($message['role'] ?? '', ['student', 'user'], true) ? 'User' : 'Assistant';
            $lines[] = $speaker.': '.Str::limit((string) ($message['text'] ?? ''), 800);
        }

        return implode("\n", $lines);
    }

    protected function offlineNotice(): string
    {
        return 'The AI provider is unavailable right now, so this answer was put together locally from the material in scope.';
    }
}
