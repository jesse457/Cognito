<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AssessmentQuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSectionQuestionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'questions' => ['required', 'array', 'min:1', 'max:20'],
            'questions.*.type' => ['required', Rule::enum(AssessmentQuestionType::class)],
            'questions.*.prompt' => ['required', 'string', 'max:500'],
            'questions.*.options' => ['nullable', 'array', 'max:4'],
            'questions.*.options.*' => ['string', 'max:500'],
            'questions.*.correct_index' => ['nullable', 'integer', 'min:0', 'max:3'],
            'questions.*.concept' => ['nullable', 'string', 'max:120'],
            'questions.*.explanation' => ['nullable', 'string', 'max:1000'],
            'questions.*.model_answer' => ['nullable', 'string', 'max:4000'],
            'questions.*.key_points' => ['nullable', 'array', 'max:8'],
            'questions.*.key_points.*' => ['string', 'max:300'],
        ];
    }
}
