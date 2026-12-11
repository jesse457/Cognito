<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a PDF file uploaded to a classroom library.
 */
class UploadClassMaterialRequest extends FormRequest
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
     * Returns the validation rules for the uploaded class PDF.
     *
     * @return array<string, mixed> Validation rules keyed by field name.
     */
    public function rules(): array
    {
        return [
            'document' => ['required', 'file', 'mimes:pdf', 'max:25600'],
        ];
    }

    /**
     * Returns the custom validation messages for the uploaded class PDF.
     *
     * @return array<string, string> Messages keyed by validation rule.
     */
    public function messages(): array
    {
        return [
            'document.mimes' => 'The file must be a PDF file to be uploaded as class material.',
            'document.max' => 'The PDF file must be smaller than 25 MB.',
        ];
    }
}
