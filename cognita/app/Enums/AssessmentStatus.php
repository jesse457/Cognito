<?php

declare(strict_types=1);

namespace App\Enums;

/** How far one student is through their course's final assessment. */
enum AssessmentStatus: string
{
    case Generating = 'generating';
    case Ready = 'ready';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Generating => 'Preparing your test',
            self::Ready => 'Ready to take',
            self::Completed => 'Completed',
            self::Failed => 'Could not be prepared',
        };
    }

    public function isReady(): bool
    {
        return $this === self::Ready;
    }

    public function isCompleted(): bool
    {
        return $this === self::Completed;
    }

    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
