<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * An in-app class activity alert for a student.
 *
 * The notification is saved to the database and broadcast over Reverb on the
 * student's private channel. A student inside the live room receives it while
 * the room page is open, and the database copy lets the alert be shown again
 * later.
 */
class ClassActivity extends Notification
{
    /**
     * @param  string  $kind  A short machine name for the event, such as assignment or session.
     * @param  string  $title  The title shown in the alert.
     * @param  string  $body  The body text shown in the alert.
     * @param  string|null  $url  The page that opens when the alert is followed.
     * @param  int|null  $classroomId  The classroom the alert belongs to, when known.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly ?int $classroomId = null,
    ) {}

    /**
     * Returns the delivery channels for this notification.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /**
     * Returns the stored and broadcast payload for this notification.
     *
     * @return array{kind: string, title: string, body: string, url: string|null, classroom_id: int|null}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'classroom_id' => $this->classroomId,
        ];
    }
}
