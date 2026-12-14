<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\Assignment;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use App\Notifications\ClassActivity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Delivers class activity alerts to the students they concern.
 *
 * A student receives an alert when an instructor posts an assignment for
 * their class or course, and when an instructor schedules a class session.
 * Alerts are stored and also broadcast over Reverb. A delivery failure is
 * reported and never blocks the assignment or session the instructor saved.
 */
class ClassNotifier
{
    /** Alerts the students who can see a newly created assignment. */
    public function assignmentPosted(Assignment $assignment): void
    {
        $this->send($this->assignmentRecipients($assignment), new ClassActivity(
            kind: 'assignment',
            title: 'New assignment',
            body: sprintf('%s was set in %s.', $assignment->title, $assignment->audienceLabel()),
            url: route('student.assignments.show', ['assignment' => $assignment->getKey()]),
            classroomId: $assignment->classroom_id === null ? null : (int) $assignment->classroom_id,
        ));
    }

    /** Alerts the students in a class that a session has been scheduled. */
    public function sessionScheduled(CallSession $session, Classroom $classroom): void
    {
        $title = $session->title ?? 'Class session';
        $startsAt = $session->starts_at?->format('D j M, H:i');

        $this->send($classroom->students()->get(), new ClassActivity(
            kind: 'session',
            title: 'Live class scheduled',
            body: $startsAt === null
                ? sprintf('%s has been scheduled for %s.', $title, $classroom->name)
                : sprintf('%s starts %s in %s.', $title, $startsAt, $classroom->name),
            url: route('student.classes.show', ['classroom' => $classroom->getKey()]),
            classroomId: (int) $classroom->getKey(),
        ));
    }

    /**
     * Returns the students who should receive an alert for an assignment.
     *
     * A classroom assignment goes to the class members. A course assignment
     * goes to the students enrolled in the course.
     *
     * @return Collection<int, User>
     */
    private function assignmentRecipients(Assignment $assignment): Collection
    {
        if ($assignment->classroom_id !== null) {
            return $assignment->classroom()
                ->first()
                ?->students()
                ->get() ?? collect();
        }

        if ($assignment->course_id === null) {
            return collect();
        }

        return User::query()
            ->whereHas('enrollments', function ($query) use ($assignment): void {
                $query->where('course_id', $assignment->course_id)
                    ->whereIn('status', EnrollmentStatus::values());
            })
            ->get();
    }

    /**
     * Sends one notification to the recipients, tolerating delivery errors.
     *
     * @param  Collection<int, User>  $recipients
     */
    private function send(Collection $recipients, ClassActivity $notification): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        try {
            Notification::send($recipients, $notification);
        } catch (Throwable $error) {
            report($error);
        }
    }
}
