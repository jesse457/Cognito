<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Course;
use App\Models\Section;
use App\Models\User;

/**
 * Defines authorization for course sections.
 *
 * Section access follows the rules for the parent course.
 */
class SectionPolicy
{
    /** Determines whether the user may view the section. */
    public function view(User $actor, Section $section): bool
    {
        return $section->course !== null && app(CoursePolicy::class)->view($actor, $section->course);
    }

    /** Determines whether the user may create a section for the course. */
    public function create(User $actor, Course $course): bool
    {
        return app(CoursePolicy::class)->manageCurriculum($actor, $course);
    }

    /** Determines whether the user may update the section. */
    public function update(User $actor, Section $section): bool
    {
        return $section->course !== null && app(CoursePolicy::class)->manageCurriculum($actor, $section->course);
    }

    /** Determines whether the user may delete the section. */
    public function delete(User $actor, Section $section): bool
    {
        return $this->update($actor, $section);
    }
}
