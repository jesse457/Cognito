<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One concept in a course's knowledge graph.
 *
 * A lesson becomes a node the first time the graph is built, so the node keeps
 * a stable identity even when the lesson's title or body is edited later.
 */
class KnowledgeNode extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'lesson_id',
        'title',
        'summary',
        'keywords',
        'kind',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return HasMany<KnowledgeEdge, $this> */
    public function outgoingEdges(): HasMany
    {
        return $this->hasMany(KnowledgeEdge::class, 'source_id');
    }

    /** @return HasMany<KnowledgeEdge, $this> */
    public function incomingEdges(): HasMany
    {
        return $this->hasMany(KnowledgeEdge::class, 'target_id');
    }

    /** Concepts that should be known before this one. @return BelongsToMany<KnowledgeNode, $this> */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgeNode::class, 'knowledge_edges', 'target_id', 'source_id')
            ->withPivot('relation', 'weight');
    }

    /** Concepts that build on this one. @return BelongsToMany<KnowledgeNode, $this> */
    public function nextConcepts(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgeNode::class, 'knowledge_edges', 'source_id', 'target_id')
            ->withPivot('relation', 'weight');
    }

    /** @return HasMany<StudentKnowledgeState, $this> */
    public function studentStates(): HasMany
    {
        return $this->hasMany(StudentKnowledgeState::class);
    }
}
