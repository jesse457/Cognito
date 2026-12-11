<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines the publishing state of a course.
 */
enum CourseStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
            self::Archived => 'Archived',
        };
    }

    /** Returns whether this status allows students to see the course. */
    public function isVisibleToStudents(): bool
    {
        return $this === self::Published;
    }

    /**
     * Returns the statuses that this case can transition to.
     *
     * A draft course can be published or archived. A published course can be archived or returned to draft. An archived course can be returned to draft so that it can be revised and published again.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Published, self::Archived],
            self::Published => [self::Archived, self::Draft],
            self::Archived => [self::Draft],
        };
    }

    /** Returns whether this case can transition to the given target status. */
    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }

    /** Returns all values that are accepted by course forms. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
