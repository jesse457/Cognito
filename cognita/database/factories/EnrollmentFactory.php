<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    /** @var class-string<Enrollment> */
    protected $model = Enrollment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'student_id' => User::factory()->student(),
            'status' => EnrollmentStatus::Active,
            'payment_status' => PaymentStatus::Free,
            'amount_paid_cents' => 0,
            'paid_at' => null,
            'payment_reference' => null,
            'enrolled_at' => now(),
            'completed_at' => null,
        ];
    }

    /** This state marks the enrollment payment as confirmed and paid. */
    public function paid(int $amountCents = 4900): static
    {
        return $this->state(fn (array $attributes): array => [
            'payment_status' => PaymentStatus::Paid->value,
            'amount_paid_cents' => $amountCents,
            'paid_at' => now(),
        ]);
    }

    /** This state marks the enrollment as reported paid and waiting for instructor confirmation. */
    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'payment_status' => PaymentStatus::Pending->value,
            'paid_at' => null,
        ]);
    }

    /** This state marks the enrollment as completed. */
    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EnrollmentStatus::Completed,
            'completed_at' => now(),
        ]);
    }
}
