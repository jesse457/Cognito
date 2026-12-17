<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Validates a password change for the signed-in user.
 *
 * The current password must match before a new password is accepted, so a
 * visitor with an open browser session cannot silently take over the account.
 */
class UpdatePasswordRequest extends FormRequest
{
    /** Returns whether the user may change their password. Any signed-in user may. */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Returns the validation rules for the password change.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ];
    }
}
