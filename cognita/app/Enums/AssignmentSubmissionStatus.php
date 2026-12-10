<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The life of one student's answer to a class assignment.
 *
 * Submitted → Graded. Nothing else may follow a submission.
 *
 * @see canTransitionTo() for the only legal move between states.
 */
enum AssignmentSubmissionStatus: string
{
    case Submitted = 'submitted';
    case Graded = 'graded';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Graded => 'Graded',
        };
    }

    public function isGraded(): bool
    {
        return $this === self::Graded;
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::Submitted => [self::Graded],
            self::Graded => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }

    /** Values stored in the status column. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
