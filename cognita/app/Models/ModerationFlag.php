<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * The result of one AI safety scan, kept as both a queue item and an audit
 * trail.
 *
 * `decision` is what the model thought; `status` is what an administrator did
 * about it. The two are kept apart so a dismissed flag still records that the
 * model once scored the content highly.
 *
 * @property string $decision
 * @property string $status
 * @property int $risk
 * @property array<string, mixed> $snapshot
 */
class ModerationFlag extends Model
{
    public const DECISION_ALLOW = 'allow';

    public const DECISION_HIDE = 'hide';

    public const STATUS_CLEAN = 'clean';

    public const STATUS_PENDING = 'pending';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUS_HIDDEN = 'hidden';

    public const STATUS_RESTORED = 'restored';

    public const STATUS_DELETED = 'deleted';

    /** @var list<string> */
    protected $fillable = [
        'moderatable_type',
        'moderatable_id',
        'risk',
        'decision',
        'status',
        'labels',
        'reasons',
        'snapshot',
        'engine',
        'provider',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'risk' => 'integer',
            'labels' => 'array',
            'reasons' => 'array',
            'snapshot' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function moderatable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::STATUS_PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** A short label for the queue: question or answer. */
    public function kind(): string
    {
        $kind = $this->snapshot['kind'] ?? null;

        return is_string($kind) && $kind !== '' ? $kind : 'question';
    }
}
