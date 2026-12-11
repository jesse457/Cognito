<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PollKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Stores one poll created during a live classroom session.
 *
 * A poll belongs to one call session and one classroom. A poll stops being available when its session ends, even if its timer has not expired.
 */
class Poll extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'call_session_id',
        'created_by',
        'kind',
        'question',
        'ends_at',
        'closed_at',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PollKind::class,
            'ends_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** Returns the classroom relation for this poll. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the session relation for this poll. @return BelongsTo<CallSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CallSession::class, 'call_session_id');
    }

    /** Returns the author relation for this poll. @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Returns the options relation for this poll. @return HasMany<PollOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('position')->orderBy('id');
    }

    /** Returns the responses relation for this poll. @return HasMany<PollResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(PollResponse::class)->orderBy('id');
    }

    /** Returns whether this poll is a multiple choice poll. */
    public function isChoice(): bool
    {
        return $this->kind === PollKind::Choice;
    }

    /** Returns whether this poll is still open for responses. */
    public function isOpen(): bool
    {
        return $this->closed_at === null && $this->ends_at->isFuture();
    }

    /** Returns the number of seconds remaining before this poll closes. Returns zero if the poll end time has passed. */
    public function secondsRemaining(): int
    {
        return max(0, $this->ends_at->getTimestamp() - Carbon::now()->getTimestamp());
    }
}
