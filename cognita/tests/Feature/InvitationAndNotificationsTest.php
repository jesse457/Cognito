<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Classroom;
use App\Models\User;
use App\Notifications\ClassActivity;
use App\Notifications\InstructorInvitation;
use App\Notifications\QueuedResetPassword;
use App\Services\AttendanceTracker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Covers instructor invitations, password resets, class alerts, and the school ID gate. */
class InvitationAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_invites_an_instructor_by_email(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from('/admin/users')
            ->post(route('admin.users.invite'), [
                'name' => 'Dr. Amara Okafor',
                'email' => 'Amara@School.edu',
            ])
            ->assertRedirect('/admin/users')
            ->assertSessionHasNoErrors();

        $instructor = User::query()->where('email', 'amara@school.edu')->first();

        $this->assertNotNull($instructor);
        $this->assertSame(UserRole::Instructor, $instructor->role);
        $this->assertSame(UserStatus::Active, $instructor->status);
        $this->assertNotNull($instructor->email_verified_at);

        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'amara@school.edu']);
        Notification::assertSentTo($instructor, InstructorInvitation::class);
        $this->assertNotNull($instructor->invited_at);
        $this->assertInstanceOf(ShouldQueue::class, new InstructorInvitation('token', 'Admin'));
    }

    public function test_a_student_can_request_a_password_reset_link(): void
    {
        Notification::fake();

        $student = User::factory()->student()->create(['email' => 'student@cognita.test']);

        $this->post(route('password.email'), ['email' => $student->email])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $student->email]);
        Notification::assertSentTo($student, QueuedResetPassword::class);
    }

    public function test_password_reset_emails_are_queued(): void
    {
        $this->assertInstanceOf(
            ShouldQueue::class,
            new QueuedResetPassword('token'),
        );
    }

    public function test_an_admin_can_resend_an_invitation(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create(['invited_at' => now()->subDay()]);

        $this->actingAs($admin)
            ->from('/admin/users')
            ->post(route('admin.users.resendInvitation', $instructor))
            ->assertRedirect('/admin/users');

        Notification::assertSentTo($instructor, InstructorInvitation::class);
        $this->assertTrue($instructor->fresh()->invited_at->isToday());
    }

    public function test_an_invitation_cannot_be_resent_to_an_uninvited_user(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.resendInvitation', $student))
            ->assertForbidden();
    }

    public function test_posting_an_assignment_alerts_the_students_in_the_class(): void
    {
        Notification::fake();

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->id,
                'title' => 'Momentum worksheet',
                'max_points' => 20,
            ])
            ->assertRedirect();

        Notification::assertSentTo($student, ClassActivity::class);
    }

    public function test_scheduling_a_session_alerts_the_students_in_the_class(): void
    {
        Notification::fake();

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('call.session.schedule', $classroom), [
                'title' => 'Momentum review',
                'starts_at' => now()->addHour()->toIso8601String(),
            ])
            ->assertRedirect();

        Notification::assertSentTo($student, ClassActivity::class);
    }

    public function test_a_student_can_list_and_read_notifications(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->id,
                'title' => 'Bell worksheet',
                'max_points' => 10,
            ])
            ->assertRedirect();

        $response = $this->actingAs($student)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.title', 'New assignment');

        $this->actingAs($student)
            ->postJson(route('notifications.read', $response->json('data.0.id')))
            ->assertOk()
            ->assertJsonPath('data.unread', 0);

        $this->actingAs($student)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('data.0.read', true);
    }

    public function test_the_notifications_page_lists_all_notifications(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->id,
                'title' => 'Page worksheet',
                'max_points' => 10,
            ])
            ->assertRedirect();

        $this->actingAs($student)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Notifications/Index')
                ->where('unread', 1)
                ->has('notifications.data', 1)
                ->where('notifications.data.0.title', 'New assignment'));
    }

    public function test_a_required_school_id_must_be_recorded_before_joining(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create([
            'instructor_id' => $instructor->id,
            'requires_school_id' => true,
            'school_id_label' => 'Student number',
        ]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)->postJson(route('call.session.schedule', $classroom), [
            'starts_at' => now()->addHour()->toIso8601String(),
        ])->assertOk();
        $this->actingAs($instructor)->postJson(route('call.session.start', $classroom))->assertOk();

        $this->actingAs($student)
            ->postJson(route('call.token', $classroom))
            ->assertForbidden();

        $this->actingAs($student)
            ->postJson(route('call.school-id', $classroom), ['school_id' => 'S-2024-01873'])
            ->assertOk()
            ->assertJsonPath('data.school_id', 'S-2024-01873');

        $this->assertDatabaseHas('classroom_memberships', [
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'school_id' => 'S-2024-01873',
        ]);

        $this->actingAs($student)
            ->postJson(route('call.token', $classroom))
            ->assertOk();

        $this->assertDatabaseHas('attendance_records', [
            'classroom_id' => $classroom->id,
            'user_id' => $student->id,
            'school_id' => 'S-2024-01873',
        ]);

        $report = app(AttendanceTracker::class)->report($classroom, now()->toDateString());

        $this->assertTrue($report['requires_school_id']);
        $this->assertSame('S-2024-01873', $report['rows'][0]['school_id']);
    }
}
