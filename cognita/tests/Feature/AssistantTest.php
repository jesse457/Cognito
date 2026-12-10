<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AssignmentSubmissionStatus;
use App\Enums\CourseStatus;
use App\Enums\LiveSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Payout;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The three role assistants.
 *
 * Each one only ever sees its own scope: a student their enrolled courses,
 * an instructor their own courses, an administrator platform aggregates.
 * Tests run with the AI provider disabled, so answers are the deterministic
 * local fallbacks built from the same retrieved material.
 */
class AssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.study.enabled' => false]);
    }

    /** @return array{0: Course, 1: Lesson} */
    private function ownedCourse(User $instructor, string $title, string $lessonContent): array
    {
        $course = Course::factory()->create([
            'instructor_id' => $instructor->getKey(),
            'title' => $title,
        ]);

        $section = Section::query()->create([
            'course_id' => $course->getKey(),
            'title' => 'Core',
            'position' => 1,
        ]);

        $lesson = $section->lessons()->create([
            'title' => 'Photosynthesis basics',
            'type' => 'article',
            'status' => 'published',
            'content' => $lessonContent,
            'duration_minutes' => 5,
            'position' => 1,
        ]);

        return [$course, $lesson];
    }

    public function test_student_assistant_answers_from_enrolled_material_only(): void
    {
        $instructor = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();

        [$course] = $this->ownedCourse($instructor, 'Biology', 'Photosynthesis is how plants convert sunlight water and carbon dioxide into glucose and oxygen inside chloroplasts.');
        $this->ownedCourse($other, 'Chemistry', 'Titration measures concentration using an indicator and a burette of standard solution.');

        Enrollment::factory()->create([
            'course_id' => $course->getKey(),
            'student_id' => $student->getKey(),
        ]);

        $this->actingAs($student)
            ->get('/student/assistant')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Student/Assistant')
                ->has('courses', 1)
                ->where('courses.0.title', 'Biology'),
            );

        $response = $this->actingAs($student)->postJson('/student/assistant/chat', [
            'question' => 'How does photosynthesis work in this course?',
        ]);

        $response->assertOk();
        $answer = $response->json('data.answer');
        $this->assertSame('local', $response->json('data.source'));
        $this->assertStringContainsString('Photosynthesis', $answer);
        $this->assertStringNotContainsString('Titration', $answer);
        $this->assertContains('Biology · Photosynthesis basics', $response->json('data.context.resources'));
    }

    public function test_student_assistant_without_enrolments_says_so(): void
    {
        $student = User::factory()->student()->create();

        $response = $this->actingAs($student)->postJson('/student/assistant/chat', [
            'question' => 'What should I revise?',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('not enrolled in any course', $response->json('data.answer'));
    }

    public function test_instructor_assistant_drafts_from_own_courses_only(): void
    {
        $instructor = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();

        $this->ownedCourse($instructor, 'Biology', 'Photosynthesis is how plants convert sunlight water and carbon dioxide into glucose and oxygen inside chloroplasts.');
        $this->ownedCourse($other, 'Chemistry', 'Titration measures concentration using an indicator and a burette of standard solution.');

        $this->actingAs($instructor)
            ->get('/instructor/assistant')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Instructor/Assistant')
                ->has('courses', 1)
                ->where('courses.0.title', 'Biology'),
            );

        $response = $this->actingAs($instructor)->postJson('/instructor/assistant/chat', [
            'question' => 'Draft quiz questions about photosynthesis',
        ]);

        $response->assertOk();
        $answer = $response->json('data.answer');
        $this->assertStringContainsString('Draft questions', $answer);
        $this->assertStringContainsString('photosynthesis', mb_strtolower($answer));
        $this->assertStringNotContainsString('Titration', $answer);
        $this->assertStringContainsString('nothing has been changed', $answer);
    }

    public function test_admin_assistant_answers_from_live_aggregates_without_records(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->student()->count(2)->create();
        User::factory()->instructor()->create();

        $this->actingAs($admin)
            ->get('/admin/assistant')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Admin/Assistant')
                ->where('snapshot.users.total', 4)
                ->where('snapshot.users.students', 2),
            );

        $response = $this->actingAs($admin)->postJson('/admin/assistant/chat', [
            'question' => 'How many users and students are there?',
        ]);

        $response->assertOk();
        $answer = $response->json('data.answer');
        $this->assertStringContainsString('total: 4', $answer);
        $this->assertStringContainsString('students: 2', $answer);
        // Aggregates only: no account email ever reaches the model or the page.
        $this->assertStringNotContainsString('@', $answer);
        $this->assertSame(4, $response->json('data.context.snapshot.users.total'));
    }

    public function test_assistants_are_role_gated(): void
    {
        $student = User::factory()->student()->create();
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($student)->get('/instructor/assistant')->assertForbidden();
        $this->actingAs($student)->get('/admin/assistant')->assertForbidden();
        $this->actingAs($student)->postJson('/instructor/assistant/chat', ['question' => 'Draft a course'])->assertForbidden();
        $this->actingAs($student)->postJson('/admin/assistant/chat', ['question' => 'How many users?'])->assertForbidden();

        $this->actingAs($instructor)->get('/student/assistant')->assertForbidden();
        $this->actingAs($instructor)->get('/admin/assistant')->assertForbidden();
        $this->actingAs($instructor)->postJson('/admin/assistant/chat', ['question' => 'How many users?'])->assertForbidden();

        $this->actingAs($admin)->get('/student/assistant')->assertForbidden();
        $this->actingAs($admin)->postJson('/student/assistant/chat', ['question' => 'Help me revise'])->assertForbidden();
    }

    public function test_guests_are_redirected_from_assistants_to_login(): void
    {
        $this->get('/student/assistant')->assertRedirect('/login');
        $this->get('/instructor/assistant')->assertRedirect('/login');
        $this->get('/admin/assistant')->assertRedirect('/login');
    }

    public function test_assistant_chat_validates_the_question(): void
    {
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->postJson('/student/assistant/chat', ['question' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('question');
    }

    public function test_state_models_cast_to_enums_and_guard_transitions(): void
    {
        $payout = Payout::query()->create([
            'instructor_id' => User::factory()->instructor()->create()->getKey(),
            'amount_cents' => 1000,
            'currency' => 'USD',
            'status' => PayoutStatus::Pending,
        ]);

        $this->assertSame(PayoutStatus::Pending, $payout->fresh()->status);
        $this->assertTrue($payout->isCommitted());
        $this->assertFalse(PayoutStatus::Paid->canTransitionTo(PayoutStatus::Pending));

        $assignment = Assignment::query()->create([
            'created_by' => User::factory()->instructor()->create()->getKey(),
            'title' => 'Homework',
            'due_at' => now()->addWeek(),
            'max_points' => 10,
        ]);

        $submission = AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->getKey(),
            'student_id' => User::factory()->student()->create()->getKey(),
            'status' => AssignmentSubmissionStatus::Submitted,
        ]);

        $this->assertSame(AssignmentSubmissionStatus::Submitted, $submission->fresh()->status);
        $this->assertFalse($submission->isGraded());
        $this->assertTrue(AssignmentSubmissionStatus::Submitted->canTransitionTo(AssignmentSubmissionStatus::Graded));
        $this->assertFalse(AssignmentSubmissionStatus::Graded->canTransitionTo(AssignmentSubmissionStatus::Submitted));

        $this->assertTrue(LiveSessionStatus::Scheduled->canTransitionTo(LiveSessionStatus::Live));
        $this->assertFalse(LiveSessionStatus::Completed->canTransitionTo(LiveSessionStatus::Live));
        $this->assertTrue(CourseStatus::Draft->canTransitionTo(CourseStatus::Published));
        $this->assertFalse(CourseStatus::Archived->canTransitionTo(CourseStatus::Published));
        $this->assertTrue(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Paid));
        $this->assertFalse(PaymentStatus::Free->canTransitionTo(PaymentStatus::Paid));
    }
}
