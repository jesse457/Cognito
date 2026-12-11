<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Stores one answer option for a poll. */
class PollOption extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'poll_id',
        'label',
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
            'position' => 'integer',
        ];
    }

    /** Returns the poll relation for this poll option. @return BelongsTo<Poll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    /** Returns the responses relation for this poll option. @return HasMany<PollResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(PollResponse::class);
    }
}
