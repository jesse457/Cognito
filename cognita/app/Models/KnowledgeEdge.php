<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A directed relationship between two concepts in the same course. */
class KnowledgeEdge extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'source_id',
        'target_id',
        'relation',
        'weight',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'float',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<KnowledgeNode, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(KnowledgeNode::class, 'source_id');
    }

    /** @return BelongsTo<KnowledgeNode, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(KnowledgeNode::class, 'target_id');
    }
}
