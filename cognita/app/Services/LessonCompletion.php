<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Support\LessonText;

/**
 * The one rule for finishing a lesson.
 *
 * A lesson completes itself once the student has actually spent the required
 * time with it: a share of the stated video duration, or the reading time of
 * the written body. Marking complete by hand is still allowed, but the course
 * no longer depends on the student remembering to press a button.
 */
class LessonCompletion
{
    public function __construct(
        private KnowledgeGraph $graph,
        private CourseAssessmentService $assessments,
    ) {}

    /**
     * @return array{
     *     progress: LessonProgress,
     *     just_completed: bool,
     *     auto_completed: bool,
     *     course_completed: bool,
     *     assessment: CourseAssessment|null
     * }
     */
    public function record(
        User $student,
        Lesson $lesson,
        int $watchedSeconds,
        ?LessonProgressStatus $requestedStatus = null,
    ): array {
        $previous = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_id', $lesson->getKey())
            ->first();

        $wasCompleted = $previous?->isCompleted() ?? false;
        $watchedSeconds = max(0, $watchedSeconds);
        $requested = $requestedStatus ?? LessonProgressStatus::InProgress;

        $status = $requested->isCompleted() || $wasCompleted
            ? LessonProgressStatus::Completed
            : LessonProgressStatus::InProgress;

        $autoCompleted = false;

        if (! $status->isCompleted() && $watchedSeconds >= $this->requiredSeconds($lesson)) {
            $status = LessonProgressStatus::Completed;
            $autoCompleted = true;
        }

        $justCompleted = $status->isCompleted() && ! $wasCompleted;

        $progress = $previous ?? new LessonProgress([
            'user_id' => (int) $student->getKey(),
            'lesson_id' => (int) $lesson->getKey(),
        ]);

        $progress->fill([
            'status' => $status,
            'watched_seconds' => max((int) ($previous?->watched_seconds ?? 0), $watchedSeconds),
            'last_viewed_at' => now(),
            'completed_at' => $status->isCompleted()
                ? ($previous?->completed_at ?? now())
                : null,
        ])->save();

        if ($justCompleted) {
            $this->graph->recordLessonCompleted($student, $lesson);
        }

        $course = $lesson->section?->course;
        $courseCompleted = $course !== null && $this->assessments->courseCompleted($student, $course);

        return [
            'progress' => $progress,
            'just_completed' => $justCompleted,
            'auto_completed' => $autoCompleted && $justCompleted,
            'course_completed' => $courseCompleted,
            'assessment' => $courseCompleted ? $this->assessments->ensureFor($student, $course) : null,
        ];
    }

    /** The time this lesson needs before it completes itself. */
    public function requiredSeconds(Lesson $lesson): int
    {
        $minimum = max(1, (int) config('study.auto_complete.min_seconds', 20));
        $duration = $lesson->duration_minutes;

        if ($lesson->type === LessonType::Video && $duration !== null) {
            $ratio = (float) config('study.auto_complete.video_ratio', 0.9);

            return max($minimum, (int) ceil($duration * 60 * $ratio));
        }

        if ($lesson->type === LessonType::Quiz && $duration !== null) {
            $ratio = (float) config('study.auto_complete.quiz_ratio', 0.8);

            return max($minimum, (int) ceil($duration * 60 * $ratio));
        }

        return LessonText::readingSeconds($lesson->content);
    }

    /** @return array{completed: int, total: int, percent: int} */
    public function courseProgress(User $student, Course $course): array
    {
        $course->loadMissing([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        $lessonIds = $course->sections->flatMap->lessons->pluck('id');
        $total = $lessonIds->count();

        $completed = $total === 0
            ? 0
            : LessonProgress::query()
                ->where('user_id', $student->getKey())
                ->whereIn('lesson_id', $lessonIds)
                ->where('status', LessonProgressStatus::Completed)
                ->count();

        return [
            'completed' => $completed,
            'total' => $total,
            'percent' => $total > 0 ? (int) round($completed / $total * 100) : 0,
        ];
    }
}
