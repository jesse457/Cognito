<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The life of one withdrawal from an instructor's platform balance.
 *
 * Pending → In transit → Paid (or Failed). Money is committed from the
 * moment the payout is requested, before the transfer lands.
 *
 * @see canTransitionTo() for the only legal moves between states.
 */
enum PayoutStatus: string
{
    case Pending = 'pending';
    case InTransit = 'in_transit';
    case Paid = 'paid';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InTransit => 'In transit',
            self::Paid => 'Paid',
            self::Failed => 'Failed',
        };
    }

    /** Money has left (or is leaving) the instructor's spendable balance. */
    public function isCommitted(): bool
    {
        return in_array($this, [self::Pending, self::InTransit, self::Paid], true);
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::InTransit, self::Paid, self::Failed],
            self::InTransit => [self::Paid, self::Failed],
            self::Paid, self::Failed => [],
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
