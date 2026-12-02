<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\LiveSessionStatus;
use App\Enums\PaymentStatus;
use App\Models\Assignment;
use App\Models\CallSession;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;

/** One place that turns a person's courses and sessions into a progress view. */
class LearningOverview
{
    public function __construct(
        private CourseAccess $access,
    ) {}

    /** @return array{courses: list<array<string, mixed>>, tasks: list<array<string, mixed>>, stats: array<string, int>} */
    public function forStudent(User $student): array
    {
        $enrollments = Enrollment::query()
            ->where('student_id', $student->getKey())
            ->whereHas('course', fn ($query) => $query->where('status', CourseStatus::Published))
            ->with([
                'course.instructor:id,name',
                'course.sections.lessons' => fn ($query) => $query->where('status', 'published'),
            ])
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->get();

        $overview = [];
        $tasks = [];
        $completedTotal = 0;
        $lessonTotal = 0;

        foreach ($enrollments as $enrollment) {
            $course = $enrollment->course;

            if ($course === null) {
                continue;
            }

            $progress = $this->access->progress($student, $course);
            $canAccess = $enrollment->grantsAccess();
            $next = $canAccess ? $this->access->nextLesson($student, $course) : null;

            $completedTotal += $progress['completed'];
            $lessonTotal += $progress['total'];

            $overview[] = [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'instructor' => $course->instructor?->name,
                'completed' => $progress['completed'],
                'total' => $progress['total'],
                'percent' => $progress['percent'],
                'payment_status' => $enrollment->payment_status->value,
                'payment_label' => $enrollment->payment_status->label(),
                'enrollment_status' => $enrollment->status->value,
                'href' => route('student.courses.show', ['course' => $course->getKey()]),
                'next_href' => $next === null
                    ? null
                    : route('student.lessons.show', ['lesson' => $next->getKey()]),
            ];

            if (! $canAccess) {
                $tasks[] = [
                    'id' => -(int) $course->getKey(),
                    'kind' => 'payment',
                    'label' => 'Unlock '.$course->title,
                    'context' => $enrollment->payment_status === PaymentStatus::Pending
                        ? 'Waiting for payment confirmation'
                        : 'Payment required',
                    'href' => route('student.payment.show', ['course' => $course->getKey()]),
                ];
            } elseif ($next !== null) {
                $tasks[] = [
                    'id' => -(int) $course->getKey(),
                    'kind' => 'course',
                    'label' => 'Continue '.$course->title,
                    'context' => $progress['percent'].'% complete',
                    'href' => route('student.lessons.show', ['lesson' => $next->getKey()]),
                ];
            }
        }

        foreach ($this->assignmentTasks($student) as $assignment) {
            $tasks[] = $assignment;
        }

        foreach ($this->upcomingSessions($enrollments->pluck('course_id')->map(static fn ($id): int => (int) $id)->all()) as $session) {
            $tasks[] = $session;
        }

        return [
            'courses' => $overview,
            'tasks' => array_slice($tasks, 0, 8),
            'stats' => [
                'courses' => count($overview),
                'completed' => $completedTotal,
                'lessons' => $lessonTotal,
                'percent' => $lessonTotal > 0 ? (int) round($completedTotal / $lessonTotal * 100) : 0,
                'assignments' => Assignment::query()
                    ->whereHas('classroom.memberships', fn ($query) => $query->where('student_id', $student->getKey()))
                    ->whereDoesntHave('submissions', fn ($query) => $query->where('student_id', $student->getKey()))
                    ->count(),
            ],
        ];
    }

    /** @return array{courses: list<array<string, mixed>>, tasks: list<array<string, mixed>>, stats: array<string, int>} */
    public function forInstructor(User $instructor): array
    {
        $courses = $instructor->courses()
            ->with(['sections.lessons'])
            ->withCount('enrollments')
            ->orderBy('title')
            ->get();

        $overview = [];
        $published = 0;
        $total = 0;
        $students = 0;

        foreach ($courses as $course) {
            $lessons = $course->sections->flatMap->lessons;
            $ready = $lessons->filter(fn (Lesson $lesson): bool => $lesson->status->value === 'published')->count();

            $published += $ready;
            $total += $lessons->count();
            $students += (int) $course->enrollments_count;

            $overview[] = [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'completed' => $ready,
                'total' => $lessons->count(),
                'percent' => $lessons->count() > 0 ? (int) round($ready / $lessons->count() * 100) : 0,
                'students' => (int) $course->enrollments_count,
                'href' => route('instructor.courses.show', ['course' => $course->getKey()]),
                'next_href' => null,
            ];
        }

        $tasks = [];

        foreach ($this->upcomingSessions(
            $courses->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        ) as $session) {
            $tasks[] = $session;
        }

        return [
            'courses' => $overview,
            'tasks' => array_slice($tasks, 0, 8),
            'stats' => [
                'courses' => count($overview),
                'completed' => $published,
                'lessons' => $total,
                'percent' => $total > 0 ? (int) round($published / $total * 100) : 0,
                'students' => $students,
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function assignmentTasks(User $student): array
    {
        return Assignment::query()
            ->whereHas('classroom.memberships', fn ($query) => $query->where('student_id', $student->getKey()))
            ->whereDoesntHave('submissions', fn ($query) => $query->where('student_id', $student->getKey()))
            ->with('classroom:id,name')
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->limit(5)
            ->get()
            ->map(static fn (Assignment $assignment): array => [
                'id' => (int) $assignment->getKey() + 2000000,
                'kind' => 'assignment',
                'label' => $assignment->title,
                'context' => $assignment->classroom?->name ?? 'Class assignment',
                'href' => route('student.assignments.index'),
            ])
            ->all();
    }

    /**
     * @param  list<int>  $courseIds
     * @return list<array<string, mixed>>
     */
    private function upcomingSessions(array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }

        return CallSession::query()
            ->with('classroom:id,name')
            ->whereIn('status', [LiveSessionStatus::Scheduled, LiveSessionStatus::Live])
            ->where(function ($query) use ($courseIds): void {
                $query->whereIn('course_id', $courseIds)
                    ->orWhereHas('classroom', fn ($inner) => $inner->whereIn('course_id', $courseIds));
            })
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(5)
            ->get()
            ->map(static fn (CallSession $session): array => [
                'id' => (int) $session->getKey() + 1000000,
                'kind' => 'call',
                'label' => $session->title ?? 'Live class',
                'context' => $session->classroom?->name ?? 'Class call',
                'href' => route('call.show', ['classroom' => $session->classroom_id]),
            ])
            ->all();
    }
}
