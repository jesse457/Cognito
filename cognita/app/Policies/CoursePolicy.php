<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CourseStatus;
use App\Enums\Permission;
use App\Models\Course;
use App\Models\User;

/** Course ownership, learner access and curriculum management. */
class CoursePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(Permission::ManageCourses) || $actor->isAdmin();
    }

    public function view(User $actor, Course $course): bool
    {
        if ($actor->isAdmin() || $this->owns($actor, $course)) {
            return true;
        }

        return $course->status === CourseStatus::Published;
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermission(Permission::ManageCourses);
    }

    public function update(User $actor, Course $course): bool
    {
        return $this->owns($actor, $course);
    }

    public function delete(User $actor, Course $course): bool
    {
        return $this->owns($actor, $course);
    }

    public function manageCurriculum(User $actor, Course $course): bool
    {
        return $actor->hasPermission(Permission::ManageCurriculum) && $this->owns($actor, $course);
    }

    /** Every learner needs an active, paid-up enrollment before content opens. */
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

    public function learn(User $actor, Course $course): bool
    {
        return $this->viewContent($actor, $course);
    }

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
