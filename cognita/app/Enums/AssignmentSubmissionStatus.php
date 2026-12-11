<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines the status of one student's submission for a class assignment.
 *
 * A submission starts as Submitted and can then move to Graded. No other transitions are allowed. See canTransitionTo() for the allowed transitions.
 */
enum AssignmentSubmissionStatus: string
{
    case Submitted = 'submitted';
    case Graded = 'graded';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Graded => 'Graded',
        };
    }

    /** Returns whether this status is Graded. */
    public function isGraded(): bool
    {
        return $this === self::Graded;
    }

    /**
     * Returns the statuses that this case can transition to.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Submitted => [self::Graded],
            self::Graded => [],
        };
    }

    /** Returns whether this case can transition to the given target status. */
    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }

    /** Returns all values that are stored in the status column. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
