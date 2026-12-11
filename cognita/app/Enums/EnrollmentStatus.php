<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines how far a student has progressed in a course enrollment. */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Completed = 'completed';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'In progress',
            self::Completed => 'Completed',
        };
    }

    /** Returns whether this enrollment is active. */
    public function isActive(): bool
    {
        return $this === self::Active;
    }

    /** Returns all values that are stored in the status column. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
