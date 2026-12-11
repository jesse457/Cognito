<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines the status of a live class session.
 *
 * A scheduled session can be entered by students before it starts. Students wait in the waiting room until the instructor starts the session. A live session is open and attendance is recorded. A completed session cannot be rejoined.
 */
enum LiveSessionStatus: string
{
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Completed = 'completed';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Live => 'Live',
            self::Completed => 'Completed',
        };
    }

    /** Returns whether this session is live. */
    public function isLive(): bool
    {
        return $this === self::Live;
    }

    /**
     * Returns the statuses that this case can transition to.
     *
     * A scheduled session can become live or completed. A live session can become completed. A completed session cannot transition to another status. A scheduled session that was never opened becomes completed when its window passes. See BoardSessions for that handling.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Scheduled => [self::Live, self::Completed],
            self::Live => [self::Completed],
            self::Completed => [],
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
