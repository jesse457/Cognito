<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\Assignment;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use App\Notifications\ClassActivity;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Delivers class activity alerts to the students they concern.
 *
 * A student receives an alert when an instructor posts an assignment for
 * their class or course, when a session is scheduled or starts, and when an
 * unsubmitted assignment is due soon or due. Alerts use the configured
 * notification channels and scheduled reminders are deduplicated per student
 * so the every-minute scheduler never sends the same reminder twice.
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
     * Reminds students who have not submitted that an assignment is due soon.
     */
    public function assignmentDueSoon(Assignment $assignment): void
    {
        if ($assignment->due_at === null) {
            return;
        }

        $eventKey = sprintf(
            'assignment:%d:due_soon:%d',
            (int) $assignment->getKey(),
            $assignment->due_at->getTimestamp(),
        );
        $label = self::durationLabel(self::minutesUntil($assignment->due_at));
        $audience = self::assignmentAudience($assignment);
        $body = $audience === null
            ? sprintf('%s is due in %s.', $assignment->title, $label)
            : sprintf('%s is due in %s in %s.', $assignment->title, $label, $audience);

        $this->send(
            $this->unsubmittedAssignmentRecipients($assignment),
            new ClassActivity(
                kind: 'assignment_due_soon',
                title: 'Assignment due soon',
                body: $body,
                url: route('student.assignments.show', ['assignment' => $assignment->getKey()]),
                classroomId: $assignment->classroom_id === null ? null : (int) $assignment->classroom_id,
                dedupeKey: $eventKey,
            ),
            $eventKey,
        );
    }

    /**
     * Alerts students who have not submitted that an assignment is due now.
     */
    public function assignmentDue(Assignment $assignment): void
    {
        if ($assignment->due_at === null) {
            return;
        }

        $eventKey = sprintf(
            'assignment:%d:due:%d',
            (int) $assignment->getKey(),
            $assignment->due_at->getTimestamp(),
        );
        $audience = self::assignmentAudience($assignment);
        $body = $audience === null
            ? sprintf('%s is due now.', $assignment->title)
            : sprintf('%s is due now in %s.', $assignment->title, $audience);

        $this->send(
            $this->unsubmittedAssignmentRecipients($assignment),
            new ClassActivity(
                kind: 'assignment_due',
                title: 'Assignment due now',
                body: $body,
                url: route('student.assignments.show', ['assignment' => $assignment->getKey()]),
                classroomId: $assignment->classroom_id === null ? null : (int) $assignment->classroom_id,
                dedupeKey: $eventKey,
            ),
            $eventKey,
        );
    }

    /**
     * Reminds the class that a scheduled session starts soon.
     */
    public function sessionReminder(CallSession $session, Classroom $classroom): void
    {
        if ($session->starts_at === null) {
            return;
        }

        $title = $session->title ?? 'Class session';
        $eventKey = sprintf(
            'session:%d:reminder:%d',
            (int) $session->getKey(),
            $session->starts_at->getTimestamp(),
        );
        $label = self::durationLabel(self::minutesUntil($session->starts_at));

        $this->send(
            $classroom->students()->get(),
            new ClassActivity(
                kind: 'session_reminder',
                title: 'Class starts soon',
                body: sprintf('%s starts in %s in %s.', $title, $label, $classroom->name),
                url: route('student.classes.show', ['classroom' => $classroom->getKey()]),
                classroomId: (int) $classroom->getKey(),
                dedupeKey: $eventKey,
            ),
            $eventKey,
        );
    }

    /**
     * Alerts the class that its scheduled session is starting now.
     */
    public function sessionStarted(CallSession $session, Classroom $classroom): void
    {
        $title = $session->title ?? 'Class session';
        $eventKey = sprintf(
            'session:%d:started:%d',
            (int) $session->getKey(),
            $session->starts_at?->getTimestamp() ?? 0,
        );

        $this->send(
            $classroom->students()->get(),
            new ClassActivity(
                kind: 'session_started',
                title: 'Class is starting now',
                body: sprintf('%s in %s is starting now. Open the class page to join.', $title, $classroom->name),
                url: route('student.classes.show', ['classroom' => $classroom->getKey()]),
                classroomId: (int) $classroom->getKey(),
                dedupeKey: $eventKey,
            ),
            $eventKey,
        );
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
            return $assignment->classroom?->students()->get() ?? collect();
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
     * Returns the students who can see an assignment and have not submitted it.
     *
     * @return Collection<int, User>
     */
    private function unsubmittedAssignmentRecipients(Assignment $assignment): Collection
    {
        $excludeSubmitted = static function ($query) use ($assignment): void {
            $query->whereDoesntHave('assignmentSubmissions', static function ($submissions) use ($assignment): void {
                $submissions->where('assignment_id', $assignment->getKey());
            });
        };

        if ($assignment->classroom_id !== null) {
            return $assignment->classroom?->students()->where($excludeSubmitted)->get() ?? collect();
        }

        if ($assignment->course_id === null) {
            return collect();
        }

        return User::query()
            ->whereHas('enrollments', function ($query) use ($assignment): void {
                $query->where('course_id', $assignment->course_id)
                    ->whereIn('status', EnrollmentStatus::values());
            })
            ->where($excludeSubmitted)
            ->get();
    }

    /**
     * Sends one notification to the recipients, tolerating delivery errors.
     *
     * When an event key is given, each recipient is claimed once before
     * sending. Cache::add is atomic, and the stored notification carries the
     * same key as a durable fallback if the cache is cleared later.
     *
     * @param  Collection<int, User>  $recipients
     */
    private function send(Collection $recipients, ClassActivity $notification, ?string $eventKey = null): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        $pending = $eventKey === null
            ? $recipients->values()
            : $recipients
                ->filter(fn (User $student): bool => $this->claim($eventKey, $student))
                ->values();

        if ($pending->isEmpty()) {
            return;
        }

        try {
            Notification::send($pending, $notification);
        } catch (Throwable $error) {
            if ($eventKey !== null) {
                $pending->each(function (User $student) use ($eventKey): void {
                    $this->release($eventKey, $student);
                });
            }

            report($error);
        }
    }

    /** Claims one reminder for a student so later scheduler runs skip it. */
    private function claim(string $eventKey, User $student): bool
    {
        $cacheKey = $this->cacheKey($eventKey, $student);

        if (Cache::has($cacheKey)) {
            return false;
        }

        $encodedKey = '"dedupe_key":"'.$eventKey.'"';

        if ($student->notifications()
            ->where('type', ClassActivity::class)
            ->where('data', 'like', '%'.$encodedKey.'%')
            ->exists()) {
            Cache::put($cacheKey, true, now()->addDays(30));

            return false;
        }

        return Cache::add($cacheKey, true, now()->addDays(30));
    }

    /** Releases a claim when delivery fails so the next scheduler run can retry. */
    private function release(string $eventKey, User $student): void
    {
        Cache::forget($this->cacheKey($eventKey, $student));
    }

    /** Returns the cache key for one student's reminder. */
    private function cacheKey(string $eventKey, User $student): string
    {
        return sprintf('notifications:dedupe:%s:%d', $eventKey, (int) $student->getKey());
    }

    /**
     * Returns a short label for the classroom or course an assignment belongs to.
     */
    private static function assignmentAudience(Assignment $assignment): ?string
    {
        if ($assignment->classroom_id !== null) {
            return $assignment->classroom?->name ?? $assignment->classroom()->value('name');
        }

        if ($assignment->course_id !== null) {
            return $assignment->course?->title ?? $assignment->course()->value('title');
        }

        return null;
    }

    /** Returns the number of whole minutes from now until the given time. */
    private static function minutesUntil(CarbonInterface $at): int
    {
        return max(1, (int) ceil(($at->getTimestamp() - now()->getTimestamp()) / 60));
    }

    /** Formats a minute count as a short duration such as "1 hour" or "45 minutes". */
    private static function durationLabel(int $minutes): string
    {
        if ($minutes >= 60) {
            $hours = intdiv($minutes, 60);
            $remaining = $minutes % 60;

            if ($remaining === 0) {
                return $hours === 1 ? '1 hour' : $hours.' hours';
            }

            $hourLabel = $hours === 1 ? '1 hour' : $hours.' hours';

            return sprintf('%s %d minutes', $hourLabel, $remaining);
        }

        return $minutes === 1 ? '1 minute' : $minutes.' minutes';
    }
}
