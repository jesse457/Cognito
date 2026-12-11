<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransactionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores one card payment collected through Stripe Checkout.
 *
 * A transaction record is created before the student is redirected to Stripe. The signed webhook completes the transaction. The enrollment remains the record used to grant course access.
 */
class PaymentTransaction extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'enrollment_id',
        'course_id',
        'student_id',
        'instructor_id',
        'reference',
        'merchant_reference',
        'amount_cents',
        'fee_cents',
        'net_cents',
        'currency',
        'status',
        'payload',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TransactionStatus::class,
            'payload' => 'array',
            'amount_cents' => 'integer',
            'fee_cents' => 'integer',
            'net_cents' => 'integer',
        ];
    }

    /** Returns the enrollment relation for this payment transaction. @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** Returns the course relation for this payment transaction. @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Returns the instructor relation for this payment transaction. @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** Returns the student relation for this payment transaction. @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
