<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the email, password, and remember flag submitted at sign-in.
 */
class LoginRequest extends FormRequest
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
     * Returns the validation rules for the sign-in form.
     *
     * @return array<string, mixed> Validation rules keyed by field name.
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ];
    }
}
