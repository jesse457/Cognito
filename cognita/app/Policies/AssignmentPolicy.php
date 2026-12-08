<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;

/**
 * Assignments are visible to the class or course they were set for, and only
 * the instructor who owns that class or course can manage them.
 */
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

    public function create(User $actor, ?Classroom $classroom = null, ?Course $course = null): bool
    {
        if ($classroom !== null) {
            return $this->owns($actor, $classroom);
        }

        return $course !== null && $this->ownsCourse($actor, $course);
    }

    public function update(User $actor, Assignment $assignment): bool
    {
        return $this->ownsAssignment($actor, $assignment);
    }

    public function delete(User $actor, Assignment $assignment): bool
    {
        return $this->update($actor, $assignment);
    }

    public function submit(User $actor, Assignment $assignment): bool
    {
        $classroom = $assignment->classroom;

        if ($classroom !== null) {
            return $this->isMember($actor, $classroom);
        }

        $course = $assignment->course;

        return $course !== null && $course->isEnrolledBy($actor);
    }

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
