<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email sent to an instructor an administrator has invited.
 *
 * The email links to the framework password reset screen with a broker token,
 * so the invited instructor sets their own password instead of receiving one.
 * Delivery is queued so inviting never blocks on SMTP.
 */
class InstructorInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly string $invitedBy,
    ) {}

    /**
     * Returns the delivery channels for this notification.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Builds the invitation email with a link to set a password. */
    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)
            ->subject('You are invited to teach on Cognita')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->invitedBy.' has invited you to join Cognita as an instructor.')
            ->line('Set your password to activate your account and start creating courses and classes.')
            ->action('Set your password', $url)
            ->line('This invitation link expires in 60 minutes. If it expires, ask an administrator to send a new invitation.')
            ->salutation('The Cognita team');
    }
}
