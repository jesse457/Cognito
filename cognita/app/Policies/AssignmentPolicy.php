<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;

/**
 * Defines authorization for assignments.
 *
 * An assignment is visible to the classroom or course it was set for. Only the instructor who owns that classroom or course can manage the assignment.
 */
class AssignmentPolicy
{
    /** Determines whether the user may view any assignments. */
    public function viewAny(User $actor): bool
    {
        return $actor->isInstructor() || $actor->isStudent() || $actor->isAdmin();
    }

    /** Determines whether the user may view the assignment. */
    public function view(User $actor, Assignment $assignment): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        $classroom = $assignment->classroom;

        if ($classroom !== null) {
            return $this->owns($actor, $classroom) || $this->isMember($actor, $classroom);
        }

        $course = $assignment->course;

        if ($course === null) {
            return false;
        }

        return $this->ownsCourse($actor, $course)
            || ($actor->isStudent() && $course->isEnrolledBy($actor));
    }

    /** Determines whether the user may create an assignment for the given classroom or course. */
    public function create(User $actor, ?Classroom $classroom = null, ?Course $course = null): bool
    {
        if ($classroom !== null) {
            return $this->owns($actor, $classroom);
        }

        return $course !== null && $this->ownsCourse($actor, $course);
    }

    /** Determines whether the user may update the assignment. */
    public function update(User $actor, Assignment $assignment): bool
    {
        return $this->ownsAssignment($actor, $assignment);
    }

    /** Determines whether the user may delete the assignment. */
    public function delete(User $actor, Assignment $assignment): bool
    {
        return $this->update($actor, $assignment);
    }

    /** Determines whether the user may submit the assignment. */
    public function submit(User $actor, Assignment $assignment): bool
    {
        $classroom = $assignment->classroom;

        if ($classroom !== null) {
            return $this->isMember($actor, $classroom);
        }

        $course = $assignment->course;

        return $course !== null && $course->isEnrolledBy($actor);
    }

    /** Determines whether the user may grade submissions for the assignment. */
    public function grade(User $actor, Assignment $assignment): bool
    {
        return $this->update($actor, $assignment);
    }

    private function ownsAssignment(User $actor, Assignment $assignment): bool
    {
        $classroom = $assignment->classroom;

        if ($classroom !== null) {
            return $this->owns($actor, $classroom);
        }

        $course = $assignment->course;

        return $course !== null && $this->ownsCourse($actor, $course);
    }

    private function owns(User $actor, Classroom $classroom): bool
    {
        return (int) $classroom->instructor_id === (int) $actor->getKey();
    }

    private function ownsCourse(User $actor, Course $course): bool
    {
        return (int) $course->instructor_id === (int) $actor->getKey();
    }

    private function isMember(User $actor, Classroom $classroom): bool
    {
        return $classroom->memberships()->where('student_id', $actor->getKey())->exists();
    }
}
