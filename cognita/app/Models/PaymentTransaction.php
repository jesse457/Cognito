<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransactionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One card payment collected with Stripe Checkout.
 *
 * A row is opened before the student is sent to Stripe and finished by the
 * signed webhook. It is the money trail; the enrolment stays the single access
 * decision.
 */
class PaymentTransaction extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'enrollment_id',
        'classroom_id',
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

    /** @return array<string, string> */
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

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
