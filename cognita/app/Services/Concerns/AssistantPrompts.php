<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use Illuminate\Support\Str;

/**
 * Provides shared helpers for the role assistant services. The helpers format the conversation for the AI model and provide the notice shown when an answer is produced without an AI provider.
 */
trait AssistantPrompts
{
    /**
     * Formats recent conversation history as text for the AI model. Returns a statement that there are no earlier turns if the history is empty.
     *
     * @param  list<array{role: string, text: string}>  $history
     */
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

    /** Returns the notice shown to the user when the AI provider is unavailable and the answer was produced locally. */
    protected function offlineNotice(): string
    {
        return 'The AI provider is unavailable right now, so this answer was put together locally from the material in scope.';
    }
}
