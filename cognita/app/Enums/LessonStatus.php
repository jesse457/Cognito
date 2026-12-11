<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines whether students can see and open a lesson. */
enum LessonStatus: string
{
    case Draft = 'draft';
    case Published = 'published';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
        };
    }

    /** Returns whether this status allows students to see the lesson. */
    public function isVisibleToStudents(): bool
    {
        return $this === self::Published;
    }

    /** Returns all values that are accepted by lesson forms. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
