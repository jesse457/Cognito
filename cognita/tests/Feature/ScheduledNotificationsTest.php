<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AssignmentSubmissionStatus;
use App\Enums\LiveSessionStatus;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ClassActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tests cover the scheduled assignment and class reminders sent to students. */
class ScheduledNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    private function assignment(Classroom $classroom, array $attributes = []): Assignment
    {
        return Assignment::query()->create(array_merge([
            'classroom_id' => $classroom->getKey(),
            'course_id' => $classroom->course_id,
            'created_by' => $classroom->instructor_id,
            'title' => 'Momentum worksheet',
            'due_at' => now()->addHour(),
            'max_points' => 20,
        ], $attributes));
    }

    private function scheduledSession(Classroom $classroom, array $attributes = []): CallSession
    {
        return $classroom->callSessions()->create(array_merge([
            'course_id' => $classroom->course_id,
            'title' => 'Momentum review',
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHours(2),
            'status' => LiveSessionStatus::Scheduled,
            'token' => Str::random(20),
            'last_seen_at' => now(),
        ], $attributes));
    }

    private function submit(User $student, Assignment $assignment): void
    {
        AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->getKey(),
            'student_id' => $student->getKey(),
            'status' => AssignmentSubmissionStatus::Submitted,
            'submitted_at' => now(),
        ]);
    }

    public function test_the_scheduler_reminds_only_unsubmitted_students_before_an_assignment_is_due(): void
    {
        Notification::fake();

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $submitted = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $this->membershipFor($submitted, $classroom);

        $assignment = $this->assignment($classroom);
        $this->submit($submitted, $assignment);

        $this->artisan('schedule:run')->assertSuccessful();

        Notification::assertSentTo($student, ClassActivity::class, function (ClassActivity $notification): bool {
            return $notification->kind === 'assignment_due_soon'
                && $notification->title === 'Assignment due soon'
                && str_contains($notification->body, 'Momentum worksheet');
        });
        Notification::assertNotSentTo($submitted, ClassActivity::class);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        $this->assertCount(1, Notification::sent($student, ClassActivity::class));
    }

    public function test_the_scheduler_reminds_only_unsubmitted_students_when_an_assignment_is_due(): void
    {
        Notification::fake();

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $submitted = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $this->membershipFor($submitted, $classroom);

        $assignment = $this->assignment($classroom, ['due_at' => now()->subMinute()]);
        $this->submit($submitted, $assignment);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        Notification::assertSentTo($student, ClassActivity::class, function (ClassActivity $notification): bool {
            return $notification->kind === 'assignment_due'
                && $notification->title === 'Assignment due now';
        });
        Notification::assertNotSentTo($submitted, ClassActivity::class);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        $this->assertCount(1, Notification::sent($student, ClassActivity::class));
    }

    public function test_course_assignment_reminders_reach_enrolled_unsubmitted_students_only(): void
    {
        Notification::fake();

        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $submitted = User::factory()->student()->create();
        Enrollment::factory()->create(['course_id' => $course->getKey(), 'student_id' => $student->getKey()]);
        Enrollment::factory()->create(['course_id' => $course->getKey(), 'student_id' => $submitted->getKey()]);

        $assignment = Assignment::query()->create([
            'classroom_id' => null,
            'course_id' => $course->getKey(),
            'created_by' => $instructor->getKey(),
            'title' => 'Course reflection',
            'due_at' => now()->addHour(),
            'max_points' => 10,
        ]);
        $this->submit($submitted, $assignment);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        Notification::assertSentTo($student, ClassActivity::class);
        Notification::assertNotSentTo($submitted, ClassActivity::class);
    }

    public function test_the_scheduler_reminds_students_before_a_class_and_when_it_starts(): void
    {
        Notification::fake();

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $session = $this->scheduledSession($classroom);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        Notification::assertSentTo($student, ClassActivity::class, function (ClassActivity $notification): bool {
            return $notification->kind === 'session_reminder'
                && $notification->title === 'Class starts soon';
        });

        $this->artisan('notifications:send-reminders')->assertSuccessful();
        $this->assertCount(1, Notification::sent($student, ClassActivity::class));

        $this->travelTo($session->starts_at);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        Notification::assertSentTo($student, ClassActivity::class, function (ClassActivity $notification): bool {
            return $notification->kind === 'session_started'
                && $notification->title === 'Class is starting now';
        });

        $this->artisan('notifications:send-reminders')->assertSuccessful();
        $this->assertCount(2, Notification::sent($student, ClassActivity::class));

        $this->travelBack();
    }

    public function test_starting_a_scheduled_class_notifies_students_once(): void
    {
        Notification::fake();

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $session = $this->scheduledSession($classroom);

        $this->actingAs($instructor)
            ->postJson(route('call.session.start', ['classroom' => $classroom]), ['session_id' => $session->getKey()])
            ->assertOk();

        Notification::assertSentTo($student, ClassActivity::class, function (ClassActivity $notification): bool {
            return $notification->kind === 'session_started';
        });
        $this->assertCount(1, Notification::sent($student, ClassActivity::class));
    }

    public function test_student_notification_channels_are_configurable_for_future_push(): void
    {
        config(['notifications.channels' => ['database', 'broadcast', 'push']]);

        $notification = new ClassActivity('assignment', 'Title', 'Body', '/student', 1, 'key');

        $student = User::factory()->student()->create();

        $this->assertSame(['database', 'broadcast', 'push'], $notification->via($student));
        $this->assertSame([
            'kind' => 'assignment',
            'title' => 'Title',
            'body' => 'Body',
            'url' => '/student',
            'classroom_id' => 1,
            'dedupe_key' => 'key',
        ], $notification->toPush($student));
    }
}
