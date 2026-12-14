<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The framework password reset email, delivered through the queue.
 *
 * Extending the framework notification keeps the broker behaviour identical,
 * while ShouldQueue makes the actual mail sending asynchronous so requesting
 * a reset never blocks on SMTP.
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;
}
