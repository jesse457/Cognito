<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines the status of one withdrawal from an instructor's platform balance.
 *
 * A payout starts as pending and can then move to in transit, paid or failed. Funds are committed when the payout is requested, before the transfer completes. See canTransitionTo() for the allowed transitions.
 */
enum PayoutStatus: string
{
    case Pending = 'pending';
    case InTransit = 'in_transit';
    case Paid = 'paid';
    case Failed = 'failed';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InTransit => 'In transit',
            self::Paid => 'Paid',
            self::Failed => 'Failed',
        };
    }

    /** Returns whether funds have been committed from the instructor's balance for this payout. */
    public function isCommitted(): bool
    {
        return in_array($this, [self::Pending, self::InTransit, self::Paid], true);
    }

    /**
     * Returns the statuses that this case can transition to.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::InTransit, self::Paid, self::Failed],
            self::InTransit => [self::Paid, self::Failed],
            self::Paid, self::Failed => [],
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
