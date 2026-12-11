<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Course;
use App\Models\CourseMaterial;
use App\Models\User;

/**
 * Defines authorization for files attached to course lessons.
 *
 * Access follows the viewing and curriculum rules for the parent course.
 */
class CourseMaterialPolicy
{
    /** Determines whether the user may view the material. */
    public function view(User $actor, CourseMaterial $material): bool
    {
        return $material->course !== null && app(CoursePolicy::class)->viewContent($actor, $material->course);
    }

    /** Determines whether the user may create a material for the course. */
    public function create(User $actor, Course $course): bool
    {
        return app(CoursePolicy::class)->manageCurriculum($actor, $course);
    }

    /** Determines whether the user may delete the material. */
    public function delete(User $actor, CourseMaterial $material): bool
    {
        return $material->course !== null && app(CoursePolicy::class)->manageCurriculum($actor, $material->course);
    }
}
