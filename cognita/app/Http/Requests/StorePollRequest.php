<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PollKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates data for creating a poll in a live class session.
 */
class StorePollRequest extends FormRequest
{
    /**
     * Returns whether the request is allowed to proceed. Authorization for the
     * target record is checked in the controller.
     *
     * @return bool Always true.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trims each poll option and removes empty options before validation. Poll
     * data in the request is replaced with the cleaned options.
     */
    protected function prepareForValidation(): void
    {
        $options = $this->input('options');

        if (! is_array($options)) {
            $options = [];
        }

        $clean = [];

        foreach ($options as $option) {
            if (! is_scalar($option)) {
                continue;
            }

            $label = trim((string) $option);

            if ($label !== '') {
                $clean[] = $label;
            }
        }

        $this->merge(['options' => $clean]);
    }

    /**
     * Returns the validation rules for a new poll. Choice polls require
     * between two and six options. The duration is in seconds.
     *
     * @return array<string, mixed> Validation rules keyed by field name.
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(PollKind::class)],
            'question' => ['required', 'string', 'max:240'],
            'duration' => ['required', 'integer', 'min:10', 'max:600'],
            'options' => ['exclude_unless:kind,'.PollKind::Choice->value, 'required', 'array', 'min:2', 'max:6'],
            'options.*' => ['string', 'max:120'],
        ];
    }
}
