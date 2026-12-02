<?php

declare(strict_types=1);

namespace App\Enums;

/** How far a student is through a course enrolment. */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'In progress',
            self::Completed => 'Completed',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
