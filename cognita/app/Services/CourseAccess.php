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
 * Determines whether a student can access course lessons.
 *
 * Access requires a course enrollment that grants access. Lessons must then be completed in order. The first published lesson is open. Each later published lesson is open only after all earlier published lessons are completed.
 */
class CourseAccess
{
    /** Returns the enrollment of the student in the course, or null if there is none. */
    public function enrollmentFor(User $student, Course $course): ?Enrollment
    {
        return $course->enrollmentFor($student);
    }

    /** Returns whether the student may access the course. Admins and the course instructor may always access it. Other students must be enrolled with access. */
    public function canAccess(User $student, Course $course): bool
    {
        if ($student->isAdmin() || (int) $course->instructor_id === (int) $student->getKey()) {
            return true;
        }

        return $course->isEnrolledBy($student);
    }

    /**
     * Returns the published lessons of the course in curriculum order.
     *
     * @return Collection<int, Lesson>
     */
    public function orderedLessons(Course $course): Collection
    {
        $course->loadMissing([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        return $course->sections->flatMap->lessons->values();
    }

    /**
     * Returns the ids of the published lessons in the course that the student has completed.
     *
     * @return Collection<int, int>
     */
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

    /** Returns whether the student may open the lesson now. The student must have course access, and all earlier published lessons must be completed. */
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

    /** Returns the first published lesson in the course that the student has not completed, or null if all lessons are completed. */
    public function nextLesson(User $student, Course $course): ?Lesson
    {
        $completed = $this->completedLessonIds($student, $course)
            ->mapWithKeys(static fn (int $id): array => [$id => true]);

        return $this->orderedLessons($course)
            ->first(fn (Lesson $lesson): bool => ! $completed->has((int) $lesson->getKey()));
    }

    /** Returns whether the student has completed every published lesson in the course. Returns false if the course has no published lessons. */
    public function courseCompleted(User $student, Course $course): bool
    {
        $lessons = $this->orderedLessons($course);

        if ($lessons->isEmpty()) {
            return false;
        }

        return $this->completedLessonIds($student, $course)->count() >= $lessons->count();
    }

    /**
     * Returns the number of completed published lessons, the total number of published lessons, and the percentage completed.
     *
     * @return array{completed: int, total: int, percent: int}
     */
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

    /** Marks the enrollment as completed in the database if the student has completed the course and the enrollment is not already completed. */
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
