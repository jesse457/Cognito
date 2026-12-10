<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How far a student is through paying for a course.
 *
 * A free course leaves the enrolment at `free`. A paid course starts at
 * `unpaid`, moves to `pending` when the student says they have paid, and only
 * reaches `paid` when the instructor confirms it. The live room checks that
 * final state, never the intent.
 */
enum PaymentStatus: string
{
    case Free = 'free';
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Unpaid => 'Unpaid',
            self::Pending => 'Awaiting confirmation',
            self::Paid => 'Paid',
        };
    }

    public function isPaid(): bool
    {
        return $this === self::Paid;
    }

    public function isPending(): bool
    {
        return $this === self::Pending;
    }

    /**
     * The only legal moves on a paid enrolment: unpaid → pending → paid.
     * The instructor may also send a pending claim back to unpaid when the
     * reported payment does not check out. A free enrolment never moves.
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

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }

    /** Values the instructor may set on a paid enrolment. */
    public static function assignable(): array
    {
        return [self::Unpaid->value, self::Pending->value, self::Paid->value];
    }
}
