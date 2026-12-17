<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\BoardSurface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates one change to the drawings on the live board.
 *
 * The action is "add" (a new stroke), "fill" (pour a colour into one empty
 * closed shape), "remove" (undo one stroke by id) or "clear" (remove every
 * stroke on one surface and page).
 */
class StoreBoardStrokeRequest extends FormRequest
{
    /**
     * Authorization is handled in the controller, which knows whether the
     * user may draw in this class right now.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns the validation rules for the stroke payload.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['add', 'fill', 'remove', 'clear'])],
            'stroke' => ['required_if:action,add', 'array'],
            'stroke.id' => ['required_if:action,add', 'integer', 'min:1', 'max:9007199254740991'],
            'stroke.tool' => [
                'required_if:action,add',
                'string',
                Rule::in(['pen', 'marker', 'eraser', 'laser', 'spotlight', 'rect', 'ellipse', 'line', 'arrow', 'triangle', 'diamond', 'pentagon', 'hexagon', 'star', 'text']),
            ],
            'stroke.color' => ['required_if:action,add', 'string', 'max:32'],
            'stroke.fill' => ['nullable', 'string', 'max:32'],
            'stroke.width' => ['required_if:action,add', 'numeric', 'min:0', 'max:1'],
            'stroke.surface' => ['required_if:action,add', Rule::enum(BoardSurface::class)],
            'stroke.page' => ['required_if:action,add', 'integer', 'min:1', 'max:2000'],
            'stroke.points' => ['required_if:action,add', 'array', 'min:1', 'max:5000'],
            'stroke.points.*' => ['array', 'size:2'],
            'stroke.points.*.*' => ['numeric', 'between:-1,2'],
            'stroke.text' => ['nullable', 'string', 'max:2000'],
            'stroke.at' => ['nullable', 'integer'],
            'stroke.by' => ['nullable', 'string', 'max:64'],
            'id' => ['required_if:action,remove,fill', 'integer', 'min:1'],
            'fill' => ['required_if:action,fill', 'string', 'max:32'],
            'surface' => ['required_if:action,clear', Rule::enum(BoardSurface::class)],
            'page' => ['required_if:action,clear', 'integer', 'min:1', 'max:2000'],
        ];
    }
}
