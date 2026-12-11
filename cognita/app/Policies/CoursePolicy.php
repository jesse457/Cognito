<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CourseStatus;
use App\Enums\Permission;
use App\Models\Course;
use App\Models\User;

/**
 * Defines authorization for courses.
 *
 * The policy covers course ownership, learner access and curriculum management. Learners must have an active enrollment with paid access before they can view course content.
 */
class CoursePolicy
{
    /** Determines whether the user may view any courses. */
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(Permission::ManageCourses) || $actor->isAdmin();
    }

    /** Determines whether the user may view the course. */
    public function view(User $actor, Course $course): bool
    {
        if ($actor->isAdmin() || $this->owns($actor, $course)) {
            return true;
        }

        return $course->status === CourseStatus::Published;
    }

    /** Determines whether the user may create a course. */
    public function create(User $actor): bool
    {
        return $actor->hasPermission(Permission::ManageCourses);
    }

    /** Determines whether the user may update the course. */
    public function update(User $actor, Course $course): bool
    {
        return $this->owns($actor, $course);
    }

    /** Determines whether the user may delete the course. */
    public function delete(User $actor, Course $course): bool
    {
        return $this->owns($actor, $course);
    }

    /** Determines whether the user may manage the curriculum for the course. */
    public function manageCurriculum(User $actor, Course $course): bool
    {
        return $actor->hasPermission(Permission::ManageCurriculum) && $this->owns($actor, $course);
    }

    /**
     * Determines whether the user may view the content of the course. Admins and the course instructor can always view content. A learner must have the Learn permission, the course must be published, and the learner must be enrolled with access.
     */
    public function viewContent(User $actor, Course $course): bool
    {
        if ($actor->isAdmin() || $this->owns($actor, $course)) {
            return true;
        }

        if (! $actor->hasPermission(Permission::Learn) || $course->status !== CourseStatus::Published) {
            return false;
        }

        return $course->isEnrolledBy($actor);
    }

    /** Determines whether the user may learn from the course. */
    public function learn(User $actor, Course $course): bool
    {
        return $this->viewContent($actor, $course);
    }

    /** Determines whether the user may enroll in the course. */
    public function enroll(User $actor, Course $course): bool
    {
        return $actor->hasPermission(Permission::Learn)
            && $course->status === CourseStatus::Published
            && ! $course->isEnrolledBy($actor);
    }

    private function owns(User $actor, Course $course): bool
    {
        return (int) $course->instructor_id === (int) $actor->getKey();
    }
}
