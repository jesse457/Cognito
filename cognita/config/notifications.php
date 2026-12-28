<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Student notification channels
    |--------------------------------------------------------------------------
    |
    | These channels are used for student alerts such as new assignments,
    | deadlines, and scheduled classes. Add a channel here after registering
    | its Laravel notification channel and credentials. A future mobile push
    | channel can be enabled by adding its name to NOTIFICATION_CHANNELS
    | without changing the notification classes or the scheduler.
    |
    */

    'channels' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('NOTIFICATION_CHANNELS', 'database,broadcast'))),
        static fn (string $channel): bool => $channel !== '',
    )),

    /*
    |--------------------------------------------------------------------------
    | Reminder windows
    |--------------------------------------------------------------------------
    |
    | The scheduler checks these windows every minute. The due window is the
    | grace period used to catch an assignment or session whose exact minute
    | was missed during a deploy or restart.
    |
    */

    'reminders' => [
        'assignment_due_soon_minutes' => (int) env('NOTIFICATION_ASSIGNMENT_DUE_SOON_MINUTES', 60),
        'assignment_due_window_minutes' => (int) env('NOTIFICATION_ASSIGNMENT_DUE_WINDOW_MINUTES', 5),
        'session_reminder_minutes' => (int) env('NOTIFICATION_SESSION_REMINDER_MINUTES', 60),
        'session_start_window_minutes' => (int) env('NOTIFICATION_SESSION_START_WINDOW_MINUTES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mobile push (future)
    |--------------------------------------------------------------------------
    |
    | A push driver can store device tokens and deliver the channel-neutral
    | payload from ClassActivity::toPush(). This config placeholder keeps the
    | push integration separate from the existing database and broadcast
    | channels.
    |
    */

    'push' => [
        'driver' => env('NOTIFICATION_PUSH_DRIVER'),
    ],

];
