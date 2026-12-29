<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\User;
use App\Services\BoardSessions;
use App\Services\DrawPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentDrawingTest extends TestCase
{
    use RefreshDatabase;

    private function member(User $student, Classroom $classroom): ClassroomMembership
    {
        return $this->membershipFor($student, $classroom);
    }

    public function test_the_instructor_can_select_which_students_may_draw(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $allowed = User::factory()->student()->create();
        $revoked = User::factory()->student()->create();
        $this->member($allowed, $classroom);
        $this->member($revoked, $classroom);

        app(BoardSessions::class)->open($classroom, $instructor);

        $this->actingAs($instructor)
            ->patchJson("/instructor/classes/{$classroom->id}/students/{$allowed->id}/drawing", ['can_draw' => true])
            ->assertOk()
            ->assertJsonPath('data.can_draw', true);

        $this->actingAs($instructor)
            ->patchJson("/instructor/classes/{$classroom->id}/students/{$revoked->id}/drawing", ['can_draw' => false])
            ->assertOk()
            ->assertJsonPath('data.can_draw', false);

        // The board state lists the student with drawing permission and excludes
        // the student without it.
        $state = $this->actingAs($instructor)
            ->patchJson("/classes/{$classroom->id}/board", ['surface' => 'canvas'])
            ->assertOk()
            ->json('data');

        $this->assertContains($allowed->id, $state['allowedDrawerIds']);
        $this->assertNotContains($revoked->id, $state['allowedDrawerIds']);
    }

    public function test_the_pen_goes_back_to_the_instructor_when_the_class_ends(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $student = User::factory()->student()->create();
        $this->member($student, $classroom);

        $session = app(BoardSessions::class)->open($classroom, $instructor);

        app(DrawPermissions::class)->set((int) $classroom->id, (int) $student->id, true);

        $this->assertTrue(app(DrawPermissions::class)->permits((int) $classroom->id, (int) $student->id));

        app(BoardSessions::class)->end($session);

        $this->assertFalse(app(DrawPermissions::class)->permits((int) $classroom->id, (int) $student->id));
    }

    public function test_only_the_class_instructor_can_change_drawing_access(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->student()->create();
        $this->member($student, $classroom);

        $this->actingAs($student)
            ->patchJson("/instructor/classes/{$classroom->id}/students/{$student->id}/drawing", ['can_draw' => false])
            ->assertForbidden();
    }
}
