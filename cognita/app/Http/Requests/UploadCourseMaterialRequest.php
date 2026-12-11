<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a file and optional title uploaded to a lesson.
 */
class UploadCourseMaterialRequest extends FormRequest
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
     * Returns the validation rules for the lesson, its optional title, and the
     * uploaded file.
     *
     * @return array<string, mixed> Validation rules keyed by field name.
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:160'],
            'lesson_id' => ['required', 'integer', 'exists:lessons,id'],
            'document' => ['required', 'file', 'mimes:pdf,doc,docx,ppt,pptx,mp4,webm,jpg,jpeg,png,zip', 'max:102400'],
        ];
    }

    /**
     * Returns the custom validation messages for the uploaded course file.
     *
     * @return array<string, string> Messages keyed by validation rule.
     */
    public function messages(): array
    {
        return [
            'document.mimes' => 'Please upload a PDF file, a document, a slide deck, a video, an image, or a zip file.',
            'document.max' => 'The file must be smaller than 100 MB.',
        ];
    }
}
