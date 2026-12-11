<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\BoardSurface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates board surface and page settings submitted for a classroom
 * board.
 */
class UpdateBoardRequest extends FormRequest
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
     * Returns the validation rules for board settings. This request only
     * changes the surface and page. Drawing strokes are submitted separately
     * and are rejected by the controller.
     *
     * @return array<string, mixed> Validation rules keyed by field name.
     */
    public function rules(): array
    {
        return [
            'surface' => ['sometimes', 'required', Rule::enum(BoardSurface::class)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2000'],
            'pages' => ['sometimes', 'integer', 'min:1', 'max:2000'],
        ];
    }
}
