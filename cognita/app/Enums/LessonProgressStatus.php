<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines how far one student has progressed in one lesson. */
enum LessonProgressStatus: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Completed = 'completed';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not started',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
        };
    }

    /** Returns whether this progress status is Completed. */
    public function isCompleted(): bool
    {
        return $this === self::Completed;
    }

    /** Returns all values that are accepted by the progress endpoint. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
