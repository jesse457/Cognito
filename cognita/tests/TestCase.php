<?php

declare(strict_types=1);

namespace Tests;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach the network by accident; each one opts in with a fake.
        Http::preventStrayRequests();
    }

    /** Put a student in a class without creating anything from the join route. */
    protected function membershipFor(User $student, Classroom $classroom): ClassroomMembership
    {
        return ClassroomMembership::query()->firstOrCreate(
            [
                'classroom_id' => $classroom->getKey(),
                'student_id' => $student->getKey(),
            ],
            ['joined_at' => now()],
        );
    }

    /** Give a student access to the course a class is linked to. */
    protected function enrollFor(User $student, Classroom $classroom, array $attributes = []): ?Enrollment
    {
        if ($classroom->course_id === null) {
            return null;
        }

        return Enrollment::query()->firstOrCreate(
            [
                'course_id' => (int) $classroom->course_id,
                'student_id' => $student->getKey(),
            ],
            array_merge([
                'status' => EnrollmentStatus::Active,
                'payment_status' => PaymentStatus::Free,
                'enrolled_at' => now(),
            ], $attributes),
        );
    }
}
