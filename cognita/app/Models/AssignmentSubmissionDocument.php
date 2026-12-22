<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stores one document attached to a student assignment submission. */
class AssignmentSubmissionDocument extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'assignment_submission_id',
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

    /** Returns the submission relation for this document. @return BelongsTo<AssignmentSubmission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(AssignmentSubmission::class, 'assignment_submission_id');
    }
}
