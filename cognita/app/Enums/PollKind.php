<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines the kind of a live poll. */
enum PollKind: string
{
    case Open = 'open';
    case Choice = 'choice';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open answer',
            self::Choice => 'Multiple choice',
        };
    }

    /** Returns whether this poll kind is a multiple choice poll. */
    public function isChoice(): bool
    {
        return $this === self::Choice;
    }

    /** Returns all values that are accepted by the poll form. */
    public static function values(): array
    {
        return array_map(static fn (self $kind): string => $kind->value, self::cases());
    }
}
