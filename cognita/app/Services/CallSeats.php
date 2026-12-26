<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CallSeat;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Manages one live call seat per account per classroom.
 *
 * A second browser or device using the same account is refused while the existing seat is current. The call heartbeat refreshes the seat, and leaving the call releases the seat. If a browser closes without leaving, the account is blocked only until the seat becomes stale.
 */
class CallSeats
{
    /** The default period, in seconds, after which a seat is considered stale if the browser closes without leaving the call. */
    public const STALE_SECONDS = 45;

    /** Claims or refreshes the live call seat for a user in a classroom. Runs in a database transaction. Creates a seat if none exists. Aborts with HTTP 409 if the account already has a current seat in another browser session. */
    public function claim(Classroom $classroom, User $user, string $sessionId): CallSeat
    {
        return DB::transaction(function () use ($classroom, $user, $sessionId): CallSeat {
            $now = now();
            $seat = CallSeat::query()
                ->where('classroom_id', $classroom->getKey())
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($seat === null) {
                return CallSeat::query()->create([
                    'classroom_id' => $classroom->getKey(),
                    'user_id' => $user->getKey(),
                    'session_id' => $sessionId,
                    'last_seen_at' => $now,
                ]);
            }

            $staleSeconds = max(15, (int) config('services.calls.stale_seat_seconds', self::STALE_SECONDS));

            if (hash_equals($seat->session_id, $sessionId)
                || $seat->last_seen_at->lt($now->copy()->subSeconds($staleSeconds))
                || ! (bool) config('services.calls.enforce_seats', true)) {
                $seat->forceFill([
                    'session_id' => $sessionId,
                    'last_seen_at' => $now,
                ])->save();

                return $seat;
            }

            abort(409, 'This account is already in this call in another browser or on another device. Leave that call first, or wait a minute if it was closed unexpectedly.');
        }, 3);
    }

    /** Deletes the live call seat for a user in a classroom if the session id matches the stored seat. This method deletes from the database. */
    public function release(Classroom $classroom, User $user, string $sessionId): void
    {
        CallSeat::query()
            ->where('classroom_id', $classroom->getKey())
            ->where('user_id', $user->getKey())
            ->where('session_id', $sessionId)
            ->delete();
    }

    /** Deletes all live call seats for a classroom from the database. */
    public function clearClassroom(Classroom $classroom): void
    {
        CallSeat::query()->where('classroom_id', $classroom->getKey())->delete();
    }
}
