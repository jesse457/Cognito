<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates data for updating a classroom.
 */
class UpdateClassroomRequest extends FormRequest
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
     * Returns the validation rules for updating a classroom. The selected
     * course must belong to the signed-in instructor.
     *
     * @return array<string, mixed> Validation rules keyed by field name.
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:120'],
            'course_id' => [
                'nullable',
                'integer',
                Rule::exists('courses', 'id')->where('instructor_id', $user->getKey()),
            ],
            'requires_school_id' => ['sometimes', 'boolean'],
            'school_id_label' => ['nullable', 'string', 'max:60'],
        ];
    }
}
