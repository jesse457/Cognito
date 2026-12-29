<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\ClassDocument;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Tests cover the student class list, class detail, attendance history, and materials. */
class StudentPanelTest extends TestCase
{
    use RefreshDatabase;

    private function enroll(User $student, Classroom $classroom): void
    {
        $this->membershipFor($student, $classroom);
    }

    private function attend(User $student, Classroom $classroom, string $date, int $minutes = 12): AttendanceRecord
    {
        $joined = Carbon::parse($date.' 09:00:00');

        return AttendanceRecord::query()->create([
            'classroom_id' => $classroom->getKey(),
            'user_id' => $student->getKey(),
            'attended_on' => $date,
            'joined_at' => $joined,
            'last_seen_at' => $joined->copy()->addMinutes($minutes),
            'left_at' => $joined->copy()->addMinutes($minutes),
        ]);
    }

    private function document(Classroom $classroom, User $uploader, string $name, int $pages = 10, int $size = 2048): ClassDocument
    {
        return ClassDocument::query()->create([
            'classroom_id' => $classroom->getKey(),
            'uploaded_by' => $uploader->getKey(),
            'name' => $name,
            'path' => 'boards/'.$classroom->getKey().'/'.$name,
            'pages' => $pages,
            'size' => $size,
        ]);
    }

    public function test_the_class_list_contains_only_joined_classes_with_their_own_totals(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->create(['instructor_id' => $instructor->getKey(), 'title' => 'Physics']);
        $mine = Classroom::factory()->forCourse($course)->create(['name' => 'Physics Cohort A']);
        $other = Classroom::factory()->create(['name' => 'Not Yours']);

        $student = User::factory()->student()->create();
        $this->enroll($student, $mine);
        $this->enroll(User::factory()->student()->create(), $other);

        $this->attend($student, $mine, now()->toDateString(), 12);
        $this->document($mine, $instructor, 'Lecture 1.pdf');

        $this->actingAs($student)
            ->get('/student/classes')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Classrooms')
                ->where('stats.classes', 1)
                ->where('stats.courses', 1)
                ->where('stats.materials', 1)
                ->has('classrooms.data', 1)
                ->where('classrooms.data.0.name', 'Physics Cohort A')
                ->where('classrooms.data.0.course', 'Physics')
                ->where('classrooms.data.0.sessions', 1)
                ->where('classrooms.data.0.time_in_class', '12 min')
                ->where('classrooms.data.0.days', 1)
                ->where('classrooms.data.0.materials', 1)
                ->where('classrooms.data.0.last_attended', 'You were in a call today.')
                ->where('classrooms.data.0.live', false)
            );

        $this->actingAs($student)
            ->get('/student/classes?q=not+yours')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Classrooms')
                ->has('classrooms.data', 0)
            );
    }

    public function test_a_student_can_open_a_class_they_joined(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create([
            'instructor_id' => $instructor->getKey(),
            'name' => 'Physics Cohort A',
        ]);
        $student = User::factory()->student()->create();
        $this->enroll($student, $classroom);
        $this->attend($student, $classroom, now()->toDateString(), 25);
        $this->document($classroom, $instructor, 'Lecture 1.pdf', 12, 4096);

        $this->actingAs($student)
            ->get("/student/classes/{$classroom->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Classroom')
                ->where('classroom.name', 'Physics Cohort A')
                ->where('classroom.members', 1)
                ->where('classroom.class_days', 1)
                ->where('summary.sessions', 1)
                ->where('summary.days', 1)
                ->where('summary.time_in_class', '25 min')
                ->has('recent.data', 1)
                ->has('materials.data', 1)
                ->where('materials.data.0.name', 'Lecture 1.pdf')
                ->where('materials.data.0.pages', 12)
            );
    }

    public function test_a_student_cannot_open_a_class_they_never_joined(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get("/student/classes/{$classroom->id}")
            ->assertForbidden();
    }

    public function test_attendance_history_is_scoped_to_the_student_and_can_be_filtered_by_class(): void
    {
        $classroomA = Classroom::factory()->create(['name' => 'Physics A']);
        $classroomB = Classroom::factory()->create(['name' => 'Physics B']);
        $student = User::factory()->student()->create();
        $this->enroll($student, $classroomA);
        $this->enroll($student, $classroomB);

        $this->attend($student, $classroomA, now()->toDateString(), 10);
        $this->attend($student, $classroomA, now()->subDay()->toDateString(), 20);
        $this->attend($student, $classroomB, now()->subDays(2)->toDateString(), 30);

        // Attendance for another student is created to exclude it from this history.
        $this->attend(User::factory()->student()->create(), $classroomA, now()->toDateString(), 99);

        $this->actingAs($student)
            ->get('/student/attendance')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Attendance')
                ->where('summary.sessions', 3)
                ->where('summary.days', 3)
                ->where('summary.streak', 3)
                ->where('summary.time_in_class', '1 h')
                ->has('sessions.data', 3)
                ->has('classrooms', 2)
            );

        $this->actingAs($student)
            ->get('/student/attendance?classroom='.$classroomB->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.classroom', $classroomB->id)
                ->where('summary.sessions', 1)
                ->where('summary.days', 1)
                ->has('sessions.data', 1)
                ->where('sessions.data.0.classroom', 'Physics B')
            );
    }

    public function test_materials_are_limited_to_joined_classes_and_searchable(): void
    {
        $instructor = User::factory()->instructor()->create();
        $mine = Classroom::factory()->create(['instructor_id' => $instructor->getKey(), 'name' => 'Mine']);
        $other = Classroom::factory()->create(['name' => 'Elsewhere']);
        $student = User::factory()->student()->create();
        $this->enroll($student, $mine);

        $this->document($mine, $instructor, 'Lecture 1.pdf');
        $this->document($mine, $instructor, 'Experiment guide.pdf', 4, 512);
        $this->document($other, $instructor, 'Secret.pdf');

        $this->actingAs($student)
            ->get('/student/materials')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Materials')
                ->where('stats.documents', 2)
                ->where('stats.classes', 1)
                ->where('stats.pages', 14)
                ->has('documents.data', 2)
            );

        $this->actingAs($student)
            ->get('/student/materials?q=experiment')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.documents', 1)
                ->has('documents.data', 1)
                ->where('documents.data.0.name', 'Experiment guide.pdf')
            );
    }

    public function test_the_class_list_is_paginated_and_preserves_search(): void
    {
        $student = User::factory()->student()->create();

        for ($i = 1; $i <= 26; $i++) {
            $classroom = Classroom::factory()->create(['name' => sprintf('Physics %02d', $i)]);
            $this->enroll($student, $classroom);
        }

        $this->actingAs($student)
            ->get('/student/classes?page=2&q=physics')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('classrooms.data', 1)
                ->where('classrooms.total', 26)
                ->where('classrooms.current_page', 2)
                ->where('filters.q', 'physics')
                ->where('classrooms.links', fn ($links): bool => collect($links)->contains(
                    fn ($link): bool => str_contains((string) ($link['url'] ?? ''), 'q=physics'),
                ))
            );
    }

    public function test_attendance_history_is_paginated_and_preserves_the_class_filter(): void
    {
        $classroom = Classroom::factory()->create(['name' => 'Physics A']);
        $student = User::factory()->student()->create();
        $this->enroll($student, $classroom);

        for ($i = 1; $i <= 27; $i++) {
            $this->attend($student, $classroom, now()->subDays($i % 20)->toDateString(), 10);
        }

        $this->actingAs($student)
            ->get('/student/attendance?page=2&classroom='.$classroom->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.classroom', $classroom->id)
                ->has('sessions.data', 2)
                ->where('sessions.total', 27)
                ->where('sessions.current_page', 2)
                ->where('sessions.links', fn ($links): bool => collect($links)->contains(
                    fn ($link): bool => str_contains((string) ($link['url'] ?? ''), 'classroom='.$classroom->id),
                ))
            );
    }
}
