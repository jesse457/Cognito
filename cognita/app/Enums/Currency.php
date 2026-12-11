<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines the currencies that can be used to price a course. */
enum Currency: string
{
    case XAF = 'XAF';
    case USD = 'USD';
    case EUR = 'EUR';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::XAF => 'Central African CFA franc (XAF)',
            self::USD => 'US dollar (USD)',
            self::EUR => 'Euro (EUR)',
        };
    }

    /** Returns the currency symbol for this case. */
    public function symbol(): string
    {
        return match ($this) {
            self::XAF => 'FCFA',
            self::USD => '$',
            self::EUR => '€',
        };
    }

    /** Returns all values that are accepted by course pricing forms. */
    public static function values(): array
    {
        return array_map(static fn (self $currency): string => $currency->value, self::cases());
    }
}
