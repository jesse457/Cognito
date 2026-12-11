<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LessonProgressStatus;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;

/**
 * Records lesson viewing activity.
 *
 * A lesson is completed only by passing its assessment. Opening a lesson marks it as in progress, so the dashboard can link to the lesson as the next lesson to continue.
 */
class LessonCompletion
{
    /** Creates the service with the course access service. */
    public function __construct(
        private CourseAccess $access,
    ) {}

    /** Marks a lesson as in progress for the student and updates the last viewed time. Creates the progress record if one does not exist. Writes to the database. Does not change a completed progress record. */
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

    /** Returns whether the student has completed the lesson. This method reads from the database. */
    public function completed(User $student, Lesson $lesson): bool
    {
        return LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_id', $lesson->getKey())
            ->where('status', LessonProgressStatus::Completed)
            ->exists();
    }

    /**
     * Returns completed lesson count, total lesson count and completion percentage for the student in the course.
     *
     * @return array{completed: int, total: int, percent: int}
     */
    public function courseProgress(User $student, Course $course): array
    {
        return $this->access->progress($student, $course);
    }
}
