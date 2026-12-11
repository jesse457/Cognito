<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Classroom;
use App\Models\Poll;
use App\Models\User;

/**
 * Defines authorization for live polls in a classroom.
 *
 * Poll access follows the classroom call access rules.
 */
class PollPolicy
{
    /** Determines whether the user may view the poll. */
    public function view(User $actor, Poll $poll): bool
    {
        return $poll->classroom !== null && app(ClassroomPolicy::class)->viewPolls($actor, $poll->classroom);
    }

    /** Determines whether the user may create a poll for the classroom. */
    public function create(User $actor, Classroom $classroom): bool
    {
        return app(ClassroomPolicy::class)->createPoll($actor, $classroom);
    }

    /** Determines whether the user may respond to the poll. */
    public function respond(User $actor, Poll $poll): bool
    {
        return $poll->classroom !== null && app(ClassroomPolicy::class)->respondToPoll($actor, $poll->classroom);
    }

    /** Determines whether the user may close the poll. */
    public function close(User $actor, Poll $poll): bool
    {
        return $poll->classroom !== null && app(ClassroomPolicy::class)->closePoll($actor, $poll->classroom);
    }

    /** Determines whether the user may update the poll. */
    public function update(User $actor, Poll $poll): bool
    {
        return $this->close($actor, $poll);
    }

    /** Determines whether the user may delete the poll. */
    public function delete(User $actor, Poll $poll): bool
    {
        return $this->close($actor, $poll);
    }
}
