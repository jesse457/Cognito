<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates an update to the signed-in user's personal details.
 */
class UpdateProfileRequest extends FormRequest
{
    /** Returns whether the user may update their profile. Any signed-in user may. */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Returns the validation rules for the profile update.
     *
     * The email must stay unique across all accounts. The signed-in user's
     * own address is excluded so saving their details without changing the
     * email does not fail the unique check.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->user()?->getKey()),
            ],
            'bio' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** Trims the text fields and turns an empty bio into null. */
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $email = $this->input('email');
        $bio = $this->input('bio');

        $this->merge([
            'name' => is_string($name) ? trim($name) : $name,
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'bio' => is_string($bio) && trim($bio) !== '' ? trim($bio) : null,
        ]);
    }
}
