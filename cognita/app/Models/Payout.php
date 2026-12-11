<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores one withdrawal from an instructor's platform balance.
 *
 * Card sale proceeds are collected in the platform Stripe account. This model records the transfer of the instructor's share to the instructor's connected Stripe account.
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

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PayoutStatus::class,
            'amount_cents' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /** Returns the instructor relation for this payout. @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** Returns whether funds have been committed from the instructor's balance for this payout. */
    public function isCommitted(): bool
    {
        return $this->status->isCommitted();
    }
}
