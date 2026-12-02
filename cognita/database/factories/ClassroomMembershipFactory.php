<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassroomMembership>
 */
class ClassroomMembershipFactory extends Factory
{
    /** @var class-string<ClassroomMembership> */
    protected $model = ClassroomMembership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'classroom_id' => Classroom::factory(),
            'student_id' => User::factory()->student(),
            'joined_at' => now(),
        ];
    }
}
