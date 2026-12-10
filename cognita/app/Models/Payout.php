<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayoutStatus;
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
            'status' => PayoutStatus::class,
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
        return $this->status->isCommitted();
    }
}
