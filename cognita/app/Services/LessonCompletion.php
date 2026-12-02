<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LessonProgressStatus;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;

/**
 * Records lesson activity.
 *
 * A lesson is only completed by passing its assessment; opening it simply
 * marks it in progress so the dashboard can offer a sensible "continue" link.
 */
class LessonCompletion
{
    public function __construct(
        private CourseAccess $access,
    ) {}

    public function viewed(User $student, Lesson $lesson): LessonProgress
    {
        $progress = LessonProgress::query()->firstOrCreate(
            [
                'user_id' => $student->getKey(),
                'lesson_id' => $lesson->getKey(),
            ],
            [
                'status' => LessonProgressStatus::InProgress,
                'last_viewed_at' => now(),
            ],
        );

        if (! $progress->isCompleted()) {
            $progress->forceFill([
                'status' => LessonProgressStatus::InProgress,
                'last_viewed_at' => now(),
            ])->save();
        }

        return $progress;
    }

    public function completed(User $student, Lesson $lesson): bool
    {
        return LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_id', $lesson->getKey())
            ->where('status', LessonProgressStatus::Completed)
            ->exists();
    }

    /** @return array{completed: int, total: int, percent: int} */
    public function courseProgress(User $student, Course $course): array
    {
        return $this->access->progress($student, $course);
    }
}
