<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Stores one student's attendance in one instructor call session.
 *
 * If a student leaves and rejoins the same session, the existing row is reused. Completed attendance is added to present_seconds and the first join time is kept. A new session creates a new row.
 */
class AttendanceRecord extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'call_session_id',
        'user_id',
        'school_id',
        'attended_on',
        'joined_at',
        'last_seen_at',
        'left_at',
        'present_seconds',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attended_on' => 'date',
            'joined_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'left_at' => 'datetime',
            'present_seconds' => 'integer',
        ];
    }

    /** Returns the classroom relation for this attendance record. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the call session relation for this attendance record. @return BelongsTo<CallSession, $this> */
    public function callSession(): BelongsTo
    {
        return $this->belongsTo(CallSession::class);
    }

    /** Returns the student relation for this attendance record. @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Returns a SQL expression for the elapsed seconds between two trusted time expressions.
     *
     * @param  string  $start  SQL expression for the start time.
     * @param  string  $end  SQL expression for the end time.
     * @return string Driver-specific SQL expression yielding seconds.
     */
    public static function elapsedSecondsSql(string $start, string $end): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "(strftime('%s', {$end}) - strftime('%s', {$start}))",
            'pgsql' => "extract(epoch from ({$end} - {$start}))",
            default => "timestampdiff(second, {$start}, {$end})",
        };
    }

    /** Returns the total attendance duration for this record in seconds. For records without a call session, the duration is calculated from the join and last seen or leave times. */
    public function seconds(): int
    {
        // Records created before call session tracking have no session id and no accumulated total. Their duration is calculated from the join and leave times.
        if ($this->call_session_id === null) {
            $end = $this->left_at ?? $this->last_seen_at;

            return max(0, $end->getTimestamp() - $this->joined_at->getTimestamp());
        }

        return max(0, (int) $this->present_seconds);
    }
}
