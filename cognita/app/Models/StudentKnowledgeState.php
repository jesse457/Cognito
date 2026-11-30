<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\KnowledgeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one student currently knows of one concept. */
class StudentKnowledgeState extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'knowledge_node_id',
        'mastery',
        'status',
        'evidence_count',
        'last_seen_at',
        'last_assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'mastery' => 'integer',
            'status' => KnowledgeStatus::class,
            'evidence_count' => 'integer',
            'last_seen_at' => 'datetime',
            'last_assessed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<KnowledgeNode, $this> */
    public function node(): BelongsTo
    {
        return $this->belongsTo(KnowledgeNode::class, 'knowledge_node_id');
    }

    public function isMastered(): bool
    {
        return $this->status === KnowledgeStatus::Mastered;
    }

    public function isWeak(): bool
    {
        return $this->status === KnowledgeStatus::Weak;
    }
}
