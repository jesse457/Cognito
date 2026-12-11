<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores the live call seat held by one signed-in account in one classroom.
 *
 * The Laravel session id identifies the browser session. A reload reuses the same session id. A different browser or device creates a different session id, and that session is refused while the existing seat is current.
 */
class CallSeat extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'user_id',
        'session_id',
        'last_seen_at',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    /** Returns the classroom relation for this call seat. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the user relation for this call seat. @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
