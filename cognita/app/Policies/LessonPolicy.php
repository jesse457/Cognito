<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\LessonStatus;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;

/**
 * Defines authorization for lessons.
 *
 * Lessons can be viewed by users who have access to the parent course. Only the course instructor with curriculum permission can create, update or delete lessons.
 */
class LessonPolicy
{
    /** Determines whether the user may view the lesson. */
    public function view(User $actor, Lesson $lesson): bool
    {
        $course = $lesson->course;

        if ($course === null) {
            return false;
        }

        $policy = app(CoursePolicy::class);

        if ($policy->manageCurriculum($actor, $course)) {
            return true;
        }

        return $lesson->status === LessonStatus::Published && $policy->viewContent($actor, $course);
    }

    /** Determines whether the user may create a lesson in the section. */
    public function create(User $actor, Section $section): bool
    {
        return $section->course !== null && app(CoursePolicy::class)->manageCurriculum($actor, $section->course);
    }

    /** Determines whether the user may update the lesson. */
    public function update(User $actor, Lesson $lesson): bool
    {
        return $lesson->course !== null && app(CoursePolicy::class)->manageCurriculum($actor, $lesson->course);
    }

    /** Determines whether the user may delete the lesson. */
    public function delete(User $actor, Lesson $lesson): bool
    {
        return $this->update($actor, $lesson);
    }

    /** Determines whether the user may record progress for the lesson. */
    public function track(User $actor, Lesson $lesson): bool
    {
        return $lesson->status === LessonStatus::Published
            && $lesson->course !== null
            && app(CoursePolicy::class)->learn($actor, $lesson->course);
    }
}
