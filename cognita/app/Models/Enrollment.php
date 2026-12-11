<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stores one student's enrollment in one course.
 *
 * Enrollment determines access to lessons. Lesson access requires an active enrollment. Paid courses also require the payment status to be paid.
 */
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'student_id',
        'status',
        'payment_status',
        'amount_paid_cents',
        'paid_at',
        'payment_reference',
        'enrolled_at',
        'completed_at',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'payment_status' => PaymentStatus::class,
            'amount_paid_cents' => 'integer',
            'paid_at' => 'datetime',
            'enrolled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** Returns the course relation for this enrollment. @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Returns the student relation for this enrollment. @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** Returns the transactions relation for this enrollment. @return HasMany<PaymentTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** Returns whether this enrollment has the Active status. */
    public function isActive(): bool
    {
        return $this->status === EnrollmentStatus::Active;
    }

    /** Returns whether this enrollment has the Completed status. */
    public function isCompleted(): bool
    {
        return $this->status === EnrollmentStatus::Completed;
    }

    /** Returns whether the payment status of this enrollment is Paid. */
    public function isPaid(): bool
    {
        return $this->payment_status === PaymentStatus::Paid;
    }

    /** Returns whether the payment status of this enrollment is Pending. */
    public function isPending(): bool
    {
        return $this->payment_status === PaymentStatus::Pending;
    }

    /** Returns whether this enrollment currently grants access to the course lessons. */
    public function grantsAccess(): bool
    {
        if (! $this->isActive() && ! $this->isCompleted()) {
            return false;
        }

        return ! $this->course->requiresPayment() || $this->isPaid();
    }
}
