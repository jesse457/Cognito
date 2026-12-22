<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stores one document attached to an assignment brief. */
class AssignmentDocument extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'assignment_id',
        'path',
        'name',
        'mime_type',
        'size',
        'position',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'position' => 'integer',
        ];
    }

    /** Returns the assignment relation for this document. @return BelongsTo<Assignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }
}
