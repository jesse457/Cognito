<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines the payment status of a course enrollment.
 *
 * A free course uses the free status. A paid course starts as unpaid. The status becomes pending when the student reports payment. The status becomes paid only when the instructor confirms the payment. Access checks use the paid status.
 */
enum PaymentStatus: string
{
    case Free = 'free';
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case Paid = 'paid';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Unpaid => 'Unpaid',
            self::Pending => 'Awaiting confirmation',
            self::Paid => 'Paid',
        };
    }

    /** Returns whether this payment status is Paid. */
    public function isPaid(): bool
    {
        return $this === self::Paid;
    }

    /** Returns whether this payment status is Pending. */
    public function isPending(): bool
    {
        return $this === self::Pending;
    }

    /**
     * Returns the statuses that this case can transition to.
     *
     * An unpaid enrollment can become pending or paid. A pending enrollment can become paid, or the instructor can return it to unpaid if the reported payment cannot be confirmed. A paid enrollment can be returned to unpaid by the instructor. A free enrollment cannot transition.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Free => [],
            self::Unpaid => [self::Pending, self::Paid],
            self::Pending => [self::Paid, self::Unpaid],
            self::Paid => [self::Unpaid],
        };
    }

    /** Returns whether this case can transition to the given target status. */
    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }

    /** Returns the values that an instructor may set on a paid enrollment. */
    public static function assignable(): array
    {
        return [self::Unpaid->value, self::Pending->value, self::Paid->value];
    }
}
