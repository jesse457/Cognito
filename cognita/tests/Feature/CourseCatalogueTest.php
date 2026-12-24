<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CourseStatus;
use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCatalogueTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Course, 1: Lesson} */
    private function publishedCourse(): array
    {
        $course = Course::factory()->create(['status' => CourseStatus::Published]);
        $section = Section::query()->create([
            'course_id' => $course->getKey(),
            'title' => 'Week 1',
            'position' => 1,
        ]);
        $lesson = $section->lessons()->create([
            'title' => 'An introduction',
            'type' => LessonType::Article,
            'status' => LessonStatus::Published,
            'content' => 'Read this first.',
            'position' => 1,
        ]);

        return [$course, $lesson];
    }

    public function test_a_student_can_browse_a_published_course_but_must_enrol_to_open_its_content(): void
    {
        [$course, $lesson] = $this->publishedCourse();
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Course')
                ->where('course.id', $course->getKey())
                ->where('enrolled', false)
                ->where('can_access', false)
                ->where('can_enroll', true)
                ->where('sections.0.title', 'Week 1')
                ->where('sections.0.lessons.0.title', 'An introduction')
                ->where('sections.0.lessons.0.unlocked', false)
            );

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson]))
            ->assertForbidden();
    }

    public function test_a_student_enrols_in_a_free_course_and_studies_it(): void
    {
        [$course, $lesson] = $this->publishedCourse();
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->post(route('student.courses.enroll', ['course' => $course]))
            ->assertRedirect(route('student.courses.show', ['course' => $course]));

        $this->assertDatabaseHas('enrollments', [
            'course_id' => $course->getKey(),
            'student_id' => $student->getKey(),
            'payment_status' => 'free',
        ]);

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('enrolled', true)
                ->where('can_access', true)
                ->where('sections.0.lessons.0.id', $lesson->getKey())
                ->where('sections.0.lessons.0.unlocked', true)
            );

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('lesson.content', 'Read this first.'));
    }

    public function test_a_student_sees_their_enrolled_courses_separately_from_explore(): void
    {
        $student = User::factory()->student()->create();
        $enrolled = Course::factory()->create();
        Enrollment::factory()->create([
            'course_id' => $enrolled->getKey(),
            'student_id' => $student->getKey(),
        ]);
        Course::factory()->create();

        $this->actingAs($student)
            ->get(route('student.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Courses')
                ->has('mine.data', 1)
                ->where('mine.data.0.id', $enrolled->getKey())
                ->where('mine.data.0.enrolled', true)
                ->where('mine.data.0.can_access', true)
                ->has('explore.data', 1)
                ->where('explore.data.0.enrolled', false)
            );
    }

    public function test_an_instructor_can_open_the_course_management_page(): void
    {
        $instructor = User::factory()->instructor()->create();
        Course::factory()->create(['instructor_id' => $instructor->getKey()]);

        $this->actingAs($instructor)
            ->get(route('instructor.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Courses')
                ->has('courses.data', 1)
            );
    }

    public function test_an_instructor_cannot_use_the_student_catalogue(): void
    {
        $instructor = User::factory()->instructor()->create();
        Course::factory()->create(['instructor_id' => $instructor->getKey()]);

        $this->actingAs($instructor)
            ->get(route('student.courses.index'))
            ->assertForbidden();
    }

    public function test_enrolled_courses_are_kept_out_of_explore(): void
    {
        $student = User::factory()->student()->create();
        $enrolled = Course::factory()->create();
        Enrollment::factory()->create([
            'course_id' => $enrolled->getKey(),
            'student_id' => $student->getKey(),
        ]);
        $discover = Course::factory()->create();

        $this->actingAs($student)
            ->get(route('student.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('mine.data', 1)
                ->where('mine.data.0.id', $enrolled->getKey())
                ->has('explore.data', 1)
                ->where('explore.data.0.id', $discover->getKey())
            );
    }

    public function test_a_draft_course_is_not_browsable(): void
    {
        $course = Course::factory()->create(['status' => CourseStatus::Draft]);
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course]))
            ->assertForbidden();
    }

    public function test_a_private_course_is_hidden_from_the_catalogue_but_opens_by_link(): void
    {
        [$course] = $this->publishedCourse();
        $course->update(['is_private' => true]);
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get(route('student.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('explore.data', 0)
                ->has('mine.data', 0)
            );

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('course.id', $course->getKey())
                ->where('course.is_private', true)
                ->where('enrolled', false)
            );

        $this->actingAs($student)
            ->post(route('student.courses.enroll', ['course' => $course]))
            ->assertRedirect(route('student.courses.show', ['course' => $course]));

        $this->actingAs($student)
            ->get(route('student.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('mine.data', 1)
                ->where('mine.data.0.id', $course->getKey())
                ->has('explore.data', 0)
            );
    }

    public function test_an_instructor_can_make_a_course_private_and_unlisted(): void
    {
        $instructor = User::factory()->instructor()->create();

        $this->actingAs($instructor)
            ->post(route('instructor.courses.store'), [
                'title' => 'Private physics',
                'status' => CourseStatus::Published->value,
                'is_private' => true,
            ])
            ->assertRedirect();

        $course = Course::query()->firstOrFail();

        $this->assertTrue($course->is_private);
        $this->assertSame(CourseStatus::Published, $course->status);

        $this->actingAs($instructor)
            ->get(route('instructor.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Courses')
                ->where('courses.data.0.is_private', true)
            );

        $this->actingAs($instructor)
            ->patch(route('instructor.courses.update', ['course' => $course]), [
                'title' => $course->title,
                'status' => CourseStatus::Published->value,
                'is_private' => false,
            ])
            ->assertRedirect();

        $this->assertFalse($course->fresh()->is_private);
    }

    public function test_joining_a_class_with_a_key_enrols_a_student_in_its_private_course(): void
    {
        $course = Course::factory()->create(['is_private' => true]);
        $classroom = Classroom::factory()->forCourse($course)->create();
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->post(route('join.store'), ['key' => $classroom->join_code])
            ->assertRedirect(route('call.show', ['classroom' => $classroom->getKey()]));

        $this->assertDatabaseHas('enrollments', [
            'course_id' => $course->getKey(),
            'student_id' => $student->getKey(),
        ]);

        $this->actingAs($student)
            ->get(route('student.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('mine.data', 1)
                ->where('mine.data.0.id', $course->getKey())
                ->has('explore.data', 0)
            );
    }

    public function test_the_catalogue_seeder_mixes_free_paid_and_lessons(): void
    {
        $this->seed([UserSeeder::class, CourseSeeder::class]);

        $this->assertGreaterThanOrEqual(6, Course::query()->count());
        $this->assertGreaterThan(0, Course::query()->where('is_paid', true)->count());
        $this->assertGreaterThan(0, Course::query()->where('is_paid', false)->count());
        $this->assertGreaterThan(10, Lesson::query()->count());

        $paid = Course::query()->where('is_paid', true)->firstOrFail();
        $this->assertGreaterThan(0, $paid->price_cents);
        $this->assertGreaterThan(0, $paid->sections()->count());
    }

    public function test_the_student_course_catalogue_is_paginated_and_searchable(): void
    {
        $student = User::factory()->student()->create();

        $enrolled = Course::factory()->create(['title' => 'Course 00']);
        Enrollment::factory()->create([
            'course_id' => $enrolled->getKey(),
            'student_id' => $student->getKey(),
        ]);
        for ($i = 1; $i <= 26; $i++) {
            Course::factory()->create(['title' => sprintf('Course %02d', $i)]);
        }

        $this->actingAs($student)
            ->get('/student/courses?page=2&q=course')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Courses')
                ->where('filters.q', 'course')
                ->has('mine.data', 1)
                ->where('mine.total', 1)
                ->has('explore.data', 1)
                ->where('explore.total', 26)
                ->where('explore.current_page', 2)
                ->where('explore.links', fn ($links): bool => collect($links)->contains(
                    fn ($link): bool => str_contains((string) ($link['url'] ?? ''), 'q=course'),
                ))
            );
    }
}
