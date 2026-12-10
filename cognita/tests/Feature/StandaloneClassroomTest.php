<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A class is its own module: key, roster, materials, board and call all
 * work with no course attached, and joining creates no enrolment.
 */
class StandaloneClassroomTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_instructor_can_create_a_class_without_a_course(): void
    {
        $instructor = User::factory()->instructor()->create();

        $response = $this->actingAs($instructor)->post(route('instructor.classes.store'), [
            'name' => 'Evening revision circle',
        ]);

        $classroom = Classroom::query()->where('name', 'Evening revision circle')->firstOrFail();

        $this->assertNull($classroom->course_id);
        $response->assertRedirect(route('instructor.classes.show', ['classroom' => $classroom->getKey()]));
    }

    public function test_a_student_joins_a_standalone_class_by_key_without_enrolling(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();

        $this->actingAs($instructor)->post(route('instructor.classes.store'), [
            'name' => 'Standalone physics',
        ]);

        $classroom = Classroom::query()->where('name', 'Standalone physics')->firstOrFail();

        $this->actingAs($student)
            ->post('/join', ['key' => $classroom->join_code])
            ->assertRedirect(route('call.show', ['classroom' => $classroom->getKey()]));

        $this->assertDatabaseHas('classroom_memberships', [
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
        ]);
        $this->assertSame(0, Enrollment::query()->where('student_id', $student->getKey())->count());
    }

    public function test_both_surfaces_open_for_a_standalone_class(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create([
            'instructor_id' => $instructor->getKey(),
            'course_id' => null,
            'join_code' => 'SOLO42',
        ]);
        $this->membershipFor($student, $classroom);

        $this->actingAs($student)
            ->get(route('student.classes.show', ['classroom' => $classroom->getKey()]))
            ->assertOk();
        $this->actingAs($student)
            ->get(route('student.classes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('classrooms.0.name', $classroom->name)
                ->where('classrooms.0.course', null),
            );

        $this->actingAs($instructor)
            ->get(route('instructor.classes.show', ['classroom' => $classroom->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('classroom.course', null)
                ->where('classroom.requires_payment', false)
                ->has('students', 1),
            );
    }

    public function test_standalone_class_materials_upload_and_attach(): void
    {
        Storage::fake('local');
        config(['filesystems.media_disk' => 'local']);

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create([
            'instructor_id' => $instructor->getKey(),
            'course_id' => null,
        ]);

        $this->actingAs($instructor)
            ->post(route('instructor.classes.materials.store', ['classroom' => $classroom->getKey()]), [
                'document' => UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('class_documents', ['classroom_id' => $classroom->getKey()]);
    }
}
