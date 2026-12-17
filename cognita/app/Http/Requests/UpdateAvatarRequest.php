<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an uploaded profile photo.
 *
 * Only common web image formats are accepted and the file must be small
 * enough to stream back to browsers without a long wait.
 */
class UpdateAvatarRequest extends FormRequest
{
    /** Returns whether the user may change their photo. Any signed-in user may. */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Returns the validation rules for the uploaded photo.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
