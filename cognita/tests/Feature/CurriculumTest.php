<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Models\AssessmentAttempt;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The self-paced half of the LMS: a course is built from sections and lessons,
 * and a student may work through them without waiting for a live session.
 */
class CurriculumTest extends TestCase
{
    use RefreshDatabase;

    private function enrolledStudent(Course $course): User
    {
        $student = User::factory()->student()->create();

        Enrollment::factory()->create([
            'course_id' => $course->getKey(),
            'student_id' => $student->getKey(),
        ]);

        return $student;
    }

    private function lesson(Course $course, LessonStatus $status = LessonStatus::Published): Lesson
    {
        $section = Section::query()->create([
            'course_id' => $course->getKey(),
            'title' => 'Week 1 — Foundations',
            'description' => 'The first steps.',
            'position' => 1,
        ]);

        return $section->lessons()->create([
            'title' => 'What is momentum?',
            'type' => LessonType::Article,
            'status' => $status,
            'content' => 'Momentum is mass multiplied by velocity.',
            'duration_minutes' => 15,
            'position' => 1,
        ]);
    }

    public function test_an_instructor_builds_a_course_outline_of_sections_and_lessons(): void
    {
        $course = Course::factory()->create();
        $instructor = $course->instructor()->firstOrFail();

        $this->actingAs($instructor)
            ->post(route('instructor.courses.sections.store', ['course' => $course->getKey()]), [
                'title' => 'Week 1 — Foundations',
                'description' => 'The first steps.',
            ])
            ->assertRedirect();

        $section = Section::query()->where('course_id', $course->getKey())->firstOrFail();

        $this->actingAs($instructor)
            ->post(route('instructor.sections.lessons.store', ['section' => $section->getKey()]), [
                'title' => 'What is momentum?',
                'type' => LessonType::Article->value,
                'status' => LessonStatus::Published->value,
                'content' => 'Momentum is mass multiplied by velocity.',
                'duration_minutes' => 15,
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->where('section_id', $section->getKey())->firstOrFail();

        $this->assertSame(LessonType::Article, $lesson->type);
        $this->assertSame(LessonStatus::Published, $lesson->status);

        $this->actingAs($instructor)
            ->get(route('instructor.courses.show', ['course' => $course->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Curriculum')
                ->where('sections.0.title', 'Week 1 — Foundations')
                ->where('sections.0.lessons.0.title', 'What is momentum?')
                ->where('sections.0.lessons.0.status', LessonStatus::Published->value)
            );
    }

    public function test_only_the_course_owner_may_manage_the_curriculum(): void
    {
        $course = Course::factory()->create();
        $other = User::factory()->instructor()->create();

        $this->actingAs($other)
            ->get(route('instructor.courses.show', ['course' => $course->getKey()]))
            ->assertForbidden();

        $this->actingAs($other)
            ->post(route('instructor.courses.sections.store', ['course' => $course->getKey()]), [
                'title' => 'Not my course',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('sections', ['course_id' => $course->getKey()]);
    }

    public function test_a_student_reads_a_published_lesson_without_any_live_session(): void
    {
        $course = Course::factory()->create();
        $student = $this->enrolledStudent($course);
        $lesson = $this->lesson($course);

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Course')
                ->where('progress.total', 1)
                ->where('progress.completed', 0)
                ->where('sections.0.lessons.0.title', 'What is momentum?')
            );

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Lesson')
                ->where('lesson.title', 'What is momentum?')
                ->where('lesson.type', LessonType::Article->value)
                ->has('lesson.key_terms')
                ->where('sections.0.lessons.0.id', $lesson->getKey())
                ->where('sections.0.lessons.0.unlocked', true)
                ->where('sections.0.lessons.0.url', route('student.lessons.show', ['lesson' => $lesson->getKey()]))
                ->where('assessment.available', false)
                ->where('assessment.preparing', true)
            );

        $progress = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_id', $lesson->getKey())
            ->firstOrFail();

        $this->assertSame(LessonProgressStatus::InProgress, $progress->status);
    }

    public function test_passing_the_lesson_assessment_completes_it_and_the_course_progress_follows(): void
    {
        $course = Course::factory()->create();
        $student = $this->enrolledStudent($course);
        $lesson = $this->lesson($course);

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson->getKey()]))
            ->assertOk();

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $lesson->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Assessment')
                ->where('assessment.title', 'What is momentum? check')
                ->has('assessment.questions', 5)
            );

        $assessment = $lesson->assessment()->with('questions')->firstOrFail();
        $answers = $assessment->questions
            ->mapWithKeys(fn ($question): array => [(string) $question->getKey() => (int) $question->correct_index])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson->getKey()]), [
                'answers' => $answers,
            ])
            ->assertRedirect(route('student.lessons.assessment.show', ['lesson' => $lesson->getKey()]));

        $progress = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_id', $lesson->getKey())
            ->firstOrFail();

        $this->assertTrue($progress->isCompleted());
        $this->assertNotNull($progress->completed_at);

        $attempt = AssessmentAttempt::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_assessment_id', $assessment->getKey())
            ->firstOrFail();

        $this->assertTrue($attempt->passed);
        $this->assertSame(100, $attempt->percent);

        $this->assertSame(
            EnrollmentStatus::Completed,
            $course->enrollmentFor($student)?->status,
        );

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('progress.completed', 1)
                ->where('progress.total', 1)
                ->where('progress.percent', 100)
            );
    }

    public function test_a_draft_course_is_hidden_from_the_student_course_list(): void
    {
        $draftCourse = Course::factory()->create(['status' => CourseStatus::Draft]);
        $student = $this->enrolledStudent($draftCourse);

        $publishedCourse = Course::factory()->create();
        Enrollment::factory()->create([
            'course_id' => $publishedCourse->getKey(),
            'student_id' => $student->getKey(),
        ]);

        $this->actingAs($student)
            ->get(route('student.courses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Courses')
                ->where('courses', fn ($courses): bool => count($courses) === 1
                    && $courses[0]['id'] === $publishedCourse->getKey())
            );
    }

    public function test_a_draft_lesson_is_hidden_from_students(): void
    {
        $course = Course::factory()->create();
        $student = $this->enrolledStudent($course);
        $lesson = $this->lesson($course, LessonStatus::Draft);

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson->getKey()]))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $lesson->getKey()]))
            ->assertForbidden();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson->getKey()]), [
                'answers' => [],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('lesson_progress', ['lesson_id' => $lesson->getKey()]);
    }

    public function test_a_student_must_enrol_before_studying_a_free_course(): void
    {
        $course = Course::factory()->create();
        $lesson = $this->lesson($course);
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get(route('student.courses.show', ['course' => $course->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Course')
                ->where('enrolled', false)
                ->where('can_access', false)
                ->where('sections.0.title', 'Week 1 — Foundations')
                ->where('sections.0.lessons.0.title', 'What is momentum?')
                ->where('sections.0.lessons.0.unlocked', false)
                ->where('sections.0.lessons.0.url', null)
                ->where('progress.total', 1)
            );

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson->getKey()]))
            ->assertForbidden();

        $this->actingAs($student)
            ->post(route('student.courses.enroll', ['course' => $course->getKey()]))
            ->assertRedirect(route('student.courses.show', ['course' => $course->getKey()]));

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('lesson.content', $lesson->content));
    }
}
