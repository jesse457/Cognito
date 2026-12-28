<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ReminderScheduler;
use Illuminate\Console\Command;

/**
 * Sends the time-based student reminders checked by the Laravel scheduler.
 */
class SendNotificationReminders extends Command
{
    protected $signature = 'notifications:send-reminders';

    protected $description = 'Send due assignment and scheduled class reminders to students';

    public function handle(ReminderScheduler $scheduler): int
    {
        $scheduler->run();

        return self::SUCCESS;
    }
}
