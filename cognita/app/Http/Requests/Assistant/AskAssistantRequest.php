<?php

declare(strict_types=1);

namespace App\Http\Requests\Assistant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * One assistant question, optionally with the conversation so far.
 *
 * Both role spellings are accepted (user/assistant from the workspace
 * assistants, student/tutor from the lesson tutor) and normalised to
 * user/assistant for the services.
 */
class AskAssistantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:2', 'max:1000'],
            'history' => ['sometimes', 'array', 'max:8'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant,student,tutor'],
            'history.*.text' => ['required_with:history', 'string', 'min:1', 'max:2000'],
        ];
    }

    /** @return list<array{role: string, text: string}> */
    public function history(): array
    {
        $rows = $this->validated('history', []);

        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(
            static fn (array $row): array => [
                'role' => in_array($row['role'] ?? '', ['student', 'user'], true) ? 'user' : 'assistant',
                'text' => (string) ($row['text'] ?? ''),
            ],
            $rows,
        ));
    }
}
