<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The one place that answers "can this student open this lesson?".
 *
 * Access is course enrollment first, then a strict sequence: the first
 * published lesson is open, and every later lesson waits for all earlier
 * published lessons to be completed.
 */
class CourseAccess
{
    public function enrollmentFor(User $student, Course $course): ?Enrollment
    {
        return $course->enrollmentFor($student);
    }

    public function canAccess(User $student, Course $course): bool
    {
        if ($student->isAdmin() || (int) $course->instructor_id === (int) $student->getKey()) {
            return true;
        }

        return $course->isEnrolledBy($student);
    }

    /** @return Collection<int, Lesson> */
    public function orderedLessons(Course $course): Collection
    {
        $course->loadMissing([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        return $course->sections->flatMap->lessons->values();
    }

    /** @return Collection<int, int> */
    public function completedLessonIds(User $student, Course $course): Collection
    {
        $lessonIds = $this->orderedLessons($course)->pluck('id');

        if ($lessonIds->isEmpty()) {
            return collect();
        }

        return LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->whereIn('lesson_id', $lessonIds)
            ->where('status', LessonProgressStatus::Completed)
            ->pluck('lesson_id')
            ->map(static fn ($id): int => (int) $id);
    }

    public function isUnlocked(User $student, Course $course, Lesson $lesson): bool
    {
        if (! $this->canAccess($student, $course)) {
            return false;
        }

        $completed = $this->completedLessonIds($student, $course)
            ->mapWithKeys(static fn (int $id): array => [$id => true]);

        foreach ($this->orderedLessons($course) as $candidate) {
            if ((int) $candidate->getKey() === (int) $lesson->getKey()) {
                return true;
            }

            if (! $completed->has((int) $candidate->getKey())) {
                return false;
            }
        }

        return false;
    }

    public function nextLesson(User $student, Course $course): ?Lesson
    {
        $completed = $this->completedLessonIds($student, $course)
            ->mapWithKeys(static fn (int $id): array => [$id => true]);

        return $this->orderedLessons($course)
            ->first(fn (Lesson $lesson): bool => ! $completed->has((int) $lesson->getKey()));
    }

    public function courseCompleted(User $student, Course $course): bool
    {
        $lessons = $this->orderedLessons($course);

        if ($lessons->isEmpty()) {
            return false;
        }

        return $this->completedLessonIds($student, $course)->count() >= $lessons->count();
    }

    /** @return array{completed: int, total: int, percent: int} */
    public function progress(User $student, Course $course): array
    {
        $total = $this->orderedLessons($course)->count();
        $completed = $this->completedLessonIds($student, $course)->count();

        return [
            'completed' => $completed,
            'total' => $total,
            'percent' => $total > 0 ? (int) round($completed / $total * 100) : 0,
        ];
    }

    public function completeEnrollment(User $student, Course $course): void
    {
        $enrollment = $this->enrollmentFor($student, $course);

        if ($enrollment === null || $enrollment->status === EnrollmentStatus::Completed) {
            return;
        }

        if (! $this->courseCompleted($student, $course)) {
            return;
        }

        $enrollment->forceFill([
            'status' => EnrollmentStatus::Completed,
            'completed_at' => now(),
        ])->save();
    }
}
