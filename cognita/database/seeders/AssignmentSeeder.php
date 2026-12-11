<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AssignmentSubmissionStatus;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * This seeder creates assignments and submissions for the student and
 * instructor assignment screens.
 *
 * This seeder can run more than once without creating duplicates.
 * Assignments are matched by classroom and title. Submissions are matched
 * by assignment and student.
 */
class AssignmentSeeder extends Seeder
{
    public function run(): void
    {
        $classroom = Classroom::query()
            ->where('name', ClassroomSeeder::PHYSICS_CLASS)
            ->first();

        $instructor = User::query()->where('email', 'instructor@cognita.test')->first();
        $studentOne = User::query()->where('email', 'student1@cognita.test')->first();
        $studentTwo = User::query()->where('email', 'student2@cognita.test')->first();

        if ($classroom === null || $instructor === null) {
            return;
        }

        $course = $classroom->course;

        $momentum = $this->assignment(
            $classroom,
            $instructor,
            'Momentum problem set',
            'Three collisions, one unknown velocity in each. Show the sign convention before substituting.',
            'Submit your working for all three problems. A photo of handwritten work is fine, as long as every step is readable.',
            now()->addDays(4),
            20,
            $course?->lessons()->where('lessons.title', 'What momentum really measures')->first(),
        );

        if ($studentOne !== null) {
            AssignmentSubmission::query()->updateOrCreate(
                [
                    'assignment_id' => $momentum->getKey(),
                    'student_id' => $studentOne->getKey(),
                ],
                [
                    'body' => 'I set right as positive and solved all three. The second collision needed the kinetic-energy check to show it was partly inelastic.',
                    'status' => AssignmentSubmissionStatus::Graded,
                    'grade' => 18,
                    'feedback' => 'Clear sign convention and a good energy check. Watch the rounding in question three.',
                    'submitted_at' => now()->subDays(2),
                    'graded_at' => now()->subDay(),
                    'graded_by' => $instructor->getKey(),
                ],
            );
        }

        $this->assignment(
            $classroom,
            $instructor,
            'Free-body diagram practice',
            'Draw the free-body diagram for the lift, the block on the ramp and the two-cart system.',
            'Label every force with its symbol and direction. Do not include forces the object exerts on something else.',
            now()->addDays(9),
            10,
            $course?->lessons()->where('lessons.title', 'Building a free-body diagram')->first(),
        );

        if ($studentTwo !== null) {
            $practice = Assignment::query()
                ->where('classroom_id', $classroom->getKey())
                ->where('title', 'Free-body diagram practice')
                ->first();

            if ($practice !== null) {
                AssignmentSubmission::query()->updateOrCreate(
                    [
                        'assignment_id' => $practice->getKey(),
                        'student_id' => $studentTwo->getKey(),
                    ],
                    [
                        'body' => 'Submitted the lift and ramp diagrams. I am still unsure about the friction direction on the ramp.',
                        'status' => AssignmentSubmissionStatus::Submitted,
                        'submitted_at' => now()->subHours(6),
                    ],
                );
            }
        }
    }

    private function assignment(
        Classroom $classroom,
        User $instructor,
        string $title,
        string $description,
        string $instructions,
        mixed $dueAt,
        int $maxPoints,
        ?Lesson $lesson,
    ): Assignment {
        return Assignment::query()->updateOrCreate(
            [
                'classroom_id' => $classroom->getKey(),
                'title' => $title,
            ],
            [
                'course_id' => $classroom->course_id,
                'lesson_id' => $lesson?->getKey(),
                'created_by' => $instructor->getKey(),
                'description' => $description,
                'instructions' => $instructions,
                'due_at' => $dueAt,
                'max_points' => $maxPoints,
            ],
        );
    }
}
