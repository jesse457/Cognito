<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Models\ClassBoard;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * This seeder creates one free physics class and one paid thermodynamics
 * class. Each class has a fixed join code and a class board.
 *
 * This seeder can run more than once without creating duplicates. Classes
 * are matched by name, so join codes do not change on rerun.
 */
class ClassroomSeeder extends Seeder
{
    public const PHYSICS_CLASS = 'Physics Cohort A';

    public const PHYSICS_CODE = 'PHY101';

    public const THERMODYNAMICS_CLASS = 'Thermodynamics Cohort A';

    public const THERMODYNAMICS_CODE = 'THERMO';

    public function run(): void
    {
        $instructor = User::query()->where('email', 'instructor@cognita.test')->first();

        if ($instructor === null) {
            return;
        }

        $physics = Course::query()
            ->where('title', CourseSeeder::PHYSICS_TITLE)
            ->where('instructor_id', $instructor->getKey())
            ->first();

        $thermodynamics = Course::query()
            ->where('title', CourseSeeder::THERMODYNAMICS_TITLE)
            ->where('instructor_id', $instructor->getKey())
            ->first();

        if ($physics !== null) {
            $classroom = $this->classroom($instructor, $physics, self::PHYSICS_CLASS, self::PHYSICS_CODE);

            foreach (['student1@cognita.test', 'student2@cognita.test'] as $email) {
                $student = User::query()->where('email', $email)->first();

                if ($student === null) {
                    continue;
                }

                $this->membership($classroom, $student, now()->subDays(9));
                $this->enrollment($physics, $student, PaymentStatus::Free, now()->subDays(9));
            }
        }

        if ($thermodynamics !== null) {
            $classroom = $this->classroom(
                $instructor,
                $thermodynamics,
                self::THERMODYNAMICS_CLASS,
                self::THERMODYNAMICS_CODE,
            );

            $student = User::query()->where('email', 'student3@cognita.test')->first();

            if ($student !== null) {
                $this->membership($classroom, $student, now()->subDays(3));
                $this->enrollment($thermodynamics, $student, PaymentStatus::Pending, now()->subDays(3));
            }
        }
    }

    private function classroom(User $instructor, Course $course, string $name, string $code): Classroom
    {
        /** @var Classroom $classroom */
        $classroom = Classroom::query()->firstOrNew([
            'instructor_id' => $instructor->getKey(),
            'name' => $name,
        ]);

        $classroom->fill(['course_id' => $course->getKey()]);
        $classroom->join_code = $code;
        $classroom->save();

        ClassBoard::query()->updateOrCreate(
            ['classroom_id' => $classroom->getKey()],
            ['surface' => 'canvas', 'title' => 'Canvas'],
        );

        return $classroom;
    }

    private function membership(Classroom $classroom, User $student, mixed $joinedAt): void
    {
        ClassroomMembership::query()->firstOrCreate(
            [
                'classroom_id' => $classroom->getKey(),
                'student_id' => $student->getKey(),
            ],
            ['joined_at' => $joinedAt],
        );
    }

    private function enrollment(Course $course, User $student, PaymentStatus $status, mixed $enrolledAt): void
    {
        Enrollment::query()->firstOrCreate(
            [
                'course_id' => $course->getKey(),
                'student_id' => $student->getKey(),
            ],
            [
                'status' => EnrollmentStatus::Active,
                'payment_status' => $status,
                'amount_paid_cents' => $status === PaymentStatus::Paid ? (int) $course->price_cents : 0,
                'paid_at' => $status === PaymentStatus::Paid ? now() : null,
                'enrolled_at' => $enrolledAt,
            ],
        );
    }
}
