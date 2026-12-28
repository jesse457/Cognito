<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LiveSessionStatus;
use App\Models\Assignment;
use App\Models\CallSession;
use Illuminate\Support\Carbon;

/**
 * Finds time-based student reminders and passes them to the notifier.
 *
 * The scheduler command runs this every minute. Each query is bounded to its
 * reminder window and each notifier event is deduplicated per student, so a
 * missed minute during a deploy is caught up without repeating an alert.
 */
class ReminderScheduler
{
    public function __construct(
        private readonly ClassNotifier $notifier,
    ) {}

    /** Sends all due assignment and session reminders for the current minute. */
    public function run(): void
    {
        $now = now();

        $this->assignmentDueSoon($now);
        $this->assignmentDue($now);
        $this->sessionReminders($now);
        $this->sessionStarts($now);
    }

    /** Reminds unsubmitted students one hour before an assignment is due. */
    private function assignmentDueSoon(Carbon $now): void
    {
        $minutes = max(1, (int) config('notifications.reminders.assignment_due_soon_minutes', 60));

        Assignment::query()
            ->with(['classroom:id,name', 'course:id,title'])
            ->whereNotNull('due_at')
            ->where('due_at', '>', $now)
            ->where('due_at', '<=', $now->copy()->addMinutes($minutes))
            ->orderBy('due_at')
            ->get()
            ->each(fn (Assignment $assignment): mixed => $this->notifier->assignmentDueSoon($assignment));
    }

    /** Reminds unsubmitted students when an assignment is due. */
    private function assignmentDue(Carbon $now): void
    {
        $window = max(1, (int) config('notifications.reminders.assignment_due_window_minutes', 5));

        Assignment::query()
            ->with(['classroom:id,name', 'course:id,title'])
            ->whereNotNull('due_at')
            ->where('due_at', '<=', $now)
            ->where('due_at', '>', $now->copy()->subMinutes($window))
            ->orderBy('due_at')
            ->get()
            ->each(fn (Assignment $assignment): mixed => $this->notifier->assignmentDue($assignment));
    }

    /** Reminds students shortly before a scheduled class starts. */
    private function sessionReminders(Carbon $now): void
    {
        $minutes = max(1, (int) config('notifications.reminders.session_reminder_minutes', 60));

        CallSession::query()
            ->with('classroom:id,name')
            ->where('status', LiveSessionStatus::Scheduled)
            ->whereNotNull('classroom_id')
            ->whereNotNull('starts_at')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->copy()->addMinutes($minutes))
            ->where(static function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderBy('starts_at')
            ->get()
            ->each(function (CallSession $session): void {
                if ($session->classroom !== null) {
                    $this->notifier->sessionReminder($session, $session->classroom);
                }
            });
    }

    /** Alerts students when a scheduled class reaches its start time or is live. */
    private function sessionStarts(Carbon $now): void
    {
        $window = max(1, (int) config('notifications.reminders.session_start_window_minutes', 5));

        CallSession::query()
            ->with('classroom:id,name')
            ->whereIn('status', [LiveSessionStatus::Scheduled->value, LiveSessionStatus::Live->value])
            ->whereNotNull('classroom_id')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', $now)
            ->where('starts_at', '>', $now->copy()->subMinutes($window))
            ->where(static function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderBy('starts_at')
            ->get()
            ->each(function (CallSession $session): void {
                if ($session->classroom !== null) {
                    $this->notifier->sessionStarted($session, $session->classroom);
                }
            });
    }
}
