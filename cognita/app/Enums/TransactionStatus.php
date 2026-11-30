<?php

declare(strict_types=1);

namespace App\Enums;

/** The life of one collected payment. */
enum TransactionStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting confirmation',
            self::Succeeded => 'Received',
            self::Failed => 'Failed',
        };
    }
}
