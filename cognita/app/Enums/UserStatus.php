<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines whether an account may sign in and use the application. */
enum UserStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
        };
    }

    /** Returns whether this status allows the user to sign in. */
    public function allowsSignIn(): bool
    {
        return $this === self::Active;
    }

    /** Returns all values that are accepted by account administration. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
