<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Classroom;
use App\Models\User;

/**
 * Defines authorization for actions within a classroom.
 *
 * Most actions require classroom ownership. Viewing actions also allow class members who have paid access where payment is required.
 */
class ClassroomPolicy
{
    /** Determines whether the user may view any classrooms. */
    public function viewAny(User $actor): bool
    {
        return $actor->isInstructor() || $actor->isStudent() || $actor->isAdmin();
    }

    /** Determines whether the user may view the classroom. */
    public function view(User $actor, Classroom $classroom): bool
    {
        return $actor->isAdmin() || $this->owns($actor, $classroom) || $this->isMember($actor, $classroom);
    }

    /** Determines whether the user may create a classroom. */
    public function create(User $actor): bool
    {
        return $actor->hasPermission(Permission::ManageClassrooms);
    }

    /** Determines whether the user may update the classroom. */
    public function update(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may delete the classroom. */
    public function delete(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may rotate the classroom join code. */
    public function rotateKey(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may manage the classroom roster. */
    public function manageRoster(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may view the classroom call. */
    public function viewCall(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom) || $this->isMember($actor, $classroom);
    }

    /** Determines whether the user may join the classroom call. */
    public function joinCall(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom)
            || ($this->isMember($actor, $classroom) && $classroom->hasPaidAccess($actor));
    }

    /** Determines whether the user may view the classroom board. */
    public function viewBoard(User $actor, Classroom $classroom): bool
    {
        return $this->joinCall($actor, $classroom);
    }

    /** Determines whether the user may manage the classroom board. */
    public function manageBoard(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may view classroom materials. */
    public function viewMaterials(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom)
            || ($this->isMember($actor, $classroom) && $classroom->hasPaidAccess($actor));
    }

    /** Determines whether the user may manage classroom materials. */
    public function manageMaterials(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may view classroom attendance. */
    public function viewAttendance(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom) || $actor->isAdmin();
    }

    /** Determines whether the user may export classroom attendance. */
    public function exportAttendance(User $actor, Classroom $classroom): bool
    {
        return $this->viewAttendance($actor, $classroom);
    }

    /** Determines whether the user may confirm payments for the classroom. */
    public function confirmPayments(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may report a payment for the classroom. */
    public function reportPayment(User $actor, Classroom $classroom): bool
    {
        return $this->isMember($actor, $classroom);
    }

    /** Determines whether the user may schedule a session for the classroom. */
    public function scheduleSession(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may start a session for the classroom. */
    public function startSession(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may end a session for the classroom. */
    public function endSession(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may restart the board for a session in the classroom. */
    public function restartSession(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may moderate the classroom call. */
    public function moderateCall(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may manage drawing permissions for the classroom. */
    public function manageDrawing(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may create a poll for the classroom. */
    public function createPoll(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may view polls for the classroom. */
    public function viewPolls(User $actor, Classroom $classroom): bool
    {
        return $this->joinCall($actor, $classroom);
    }

    /** Determines whether the user may respond to polls for the classroom. */
    public function respondToPoll(User $actor, Classroom $classroom): bool
    {
        return ! $this->owns($actor, $classroom) && $this->joinCall($actor, $classroom);
    }

    /** Determines whether the user may close a poll for the classroom. */
    public function closePoll(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    /** Determines whether the user may view the managed classroom. */
    public function viewManagedClass(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    private function owns(User $actor, Classroom $classroom): bool
    {
        return (int) $classroom->instructor_id === (int) $actor->getKey();
    }

    private function isMember(User $actor, Classroom $classroom): bool
    {
        return $classroom->memberships()->where('student_id', $actor->getKey())->exists();
    }
}
