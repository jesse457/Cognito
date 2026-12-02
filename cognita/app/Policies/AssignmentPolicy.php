<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\User;

/** Class assignments are visible to the class and managed by its instructor. */
class AssignmentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isInstructor() || $actor->isStudent() || $actor->isAdmin();
    }

    public function view(User $actor, Assignment $assignment): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        $classroom = $assignment->classroom;

        if ($classroom === null) {
            return false;
        }

        return $this->owns($actor, $classroom) || $this->isMember($actor, $classroom);
    }

    public function create(User $actor, Classroom $classroom): bool
    {
        return $this->owns($actor, $classroom);
    }

    public function update(User $actor, Assignment $assignment): bool
    {
        return $assignment->classroom !== null && $this->owns($actor, $assignment->classroom);
    }

    public function delete(User $actor, Assignment $assignment): bool
    {
        return $this->update($actor, $assignment);
    }

    public function submit(User $actor, Assignment $assignment): bool
    {
        return $assignment->classroom !== null
            && $this->isMember($actor, $assignment->classroom);
    }

    public function grade(User $actor, Assignment $assignment): bool
    {
        return $this->update($actor, $assignment);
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
