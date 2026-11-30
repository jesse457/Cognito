<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One withdrawal from an instructor's platform balance.
 *
 * The money from a card sale is collected on the Cognita Stripe account. This
 * row records the transfer that carried the instructor's share to their own
 * connected Stripe account.
 */
class Payout extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    /** @var list<string> */
    protected $fillable = [
        'instructor_id',
        'amount_cents',
        'currency',
        'status',
        'reference',
        'paid_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function isCommitted(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_IN_TRANSIT, self::STATUS_PAID], true);
    }
}
