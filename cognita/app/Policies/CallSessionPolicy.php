<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;

/**
 * Defines authorization for live class sessions.
 *
 * Classroom ownership determines access for most session actions. Class members may view a session and may join a session if they have paid access where payment is required.
 */
class CallSessionPolicy
{
    /** Determines whether the user may view the session. */
    public function view(User $actor, CallSession $session): bool
    {
        return $this->owner($actor, (int) $session->classroom?->instructor_id)
            || $session->classroom?->memberships()->where('student_id', $actor->getKey())->exists() === true;
    }

    /** Determines whether the user may schedule a session for the classroom. */
    public function schedule(User $actor, Classroom $classroom): bool
    {
        return $this->owner($actor, (int) $classroom->instructor_id);
    }

    /** Determines whether the user may start a session for the classroom. */
    public function start(User $actor, Classroom $classroom): bool
    {
        return $this->owner($actor, (int) $classroom->instructor_id);
    }

    /** Determines whether the user may end a session for the classroom. */
    public function end(User $actor, Classroom $classroom): bool
    {
        return $this->owner($actor, (int) $classroom->instructor_id);
    }

    /** Determines whether the user may restart the board for a session in the classroom. */
    public function restart(User $actor, Classroom $classroom): bool
    {
        return $this->owner($actor, (int) $classroom->instructor_id);
    }

    /** Determines whether the user may join a session for the classroom. */
    public function join(User $actor, Classroom $classroom): bool
    {
        return $this->owner($actor, (int) $classroom->instructor_id)
            || $classroom->hasPaidAccess($actor);
    }

    /** Determines whether the user may update the session. */
    public function update(User $actor, CallSession $session): bool
    {
        return $this->owner($actor, (int) $session->classroom?->instructor_id);
    }

    /** Determines whether the user may delete the session. */
    public function delete(User $actor, CallSession $session): bool
    {
        return $this->owner($actor, (int) $session->classroom?->instructor_id);
    }

    private function owner(User $actor, int $instructorId): bool
    {
        return $instructorId !== 0 && $instructorId === (int) $actor->getKey();
    }
}
