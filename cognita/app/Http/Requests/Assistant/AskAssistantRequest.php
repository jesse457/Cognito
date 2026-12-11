<?php

declare(strict_types=1);

namespace App\Http\Requests\Assistant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates one assistant question and its optional conversation history.
 * History roles student and tutor are accepted and converted to user and
 * assistant.
 */
class AskAssistantRequest extends FormRequest
{
    /**
     * Returns whether a user is signed in with the current request.
     *
     * @return bool True when a user is signed in.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Returns the validation rules for the question and conversation history.
     * History roles may be user, assistant, student, or tutor.
     *
     * @return array<string, mixed> Validation rules keyed by field name.
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:2', 'max:1000'],
            'history' => ['sometimes', 'array', 'max:8'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant,student,tutor'],
            'history.*.text' => ['required_with:history', 'string', 'min:1', 'max:2000'],
        ];
    }

    /**
     * Returns the validated conversation history with roles converted to user
     * and assistant.
     *
     * @return list<array{role: string, text: string}>
     */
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
