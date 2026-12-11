<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines the status of one collected payment transaction. */
enum TransactionStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting confirmation',
            self::Succeeded => 'Received',
            self::Failed => 'Failed',
        };
    }
}
