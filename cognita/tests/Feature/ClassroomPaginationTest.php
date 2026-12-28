<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LiveSessionStatus;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tests cover server-side pagination for the instructor classroom detail page. */
class ClassroomPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_class_page_paginates_sessions_students_and_assignments_with_five_rows(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);

        foreach (range(1, 7) as $number) {
            $student = User::factory()->student()->create(['name' => sprintf('Student %02d', $number)]);
            $this->membershipFor($student, $classroom);

            Assignment::query()->create([
                'classroom_id' => $classroom->getKey(),
                'course_id' => $classroom->course_id,
                'created_by' => $instructor->getKey(),
                'title' => 'Assignment '.$number,
                'due_at' => now()->addDays($number),
                'max_points' => 10,
            ]);

            $classroom->callSessions()->create([
                'course_id' => $classroom->course_id,
                'title' => 'Session '.$number,
                'starts_at' => now()->addHours($number),
                'ends_at' => now()->addHours($number + 1),
                'status' => LiveSessionStatus::Scheduled,
                'token' => Str::random(20),
                'last_seen_at' => now(),
            ]);
        }

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Classroom')
                ->has('students.data', 5)
                ->where('students.total', 7)
                ->where('students.per_page', 5)
                ->where('students.current_page', 1)
                ->has('sessions.data', 5)
                ->where('sessions.total', 7)
                ->where('sessions.per_page', 5)
                ->has('assignments.data', 5)
                ->where('assignments.total', 7)
                ->where('assignments.per_page', 5)
            );

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}?students_page=2&sessions_page=2&assignments_page=2")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('students.data', 2)
                ->where('students.current_page', 2)
                ->has('sessions.data', 2)
                ->where('sessions.current_page', 2)
                ->has('assignments.data', 2)
                ->where('assignments.current_page', 2)
            );
    }
}
