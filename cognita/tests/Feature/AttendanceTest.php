<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function membership(User $student, Classroom $classroom): void
    {
        $this->membershipFor($student, $classroom);
    }

    private function openRoom(Classroom $classroom): CallSession
    {
        $instructor = $classroom->instructor()->firstOrFail();

        $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/call/session/touch")
            ->assertOk();

        return $classroom->callSessions()->latest('id')->firstOrFail();
    }

    public function test_a_student_join_starts_an_attendance_record(): void
    {
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create();
        $this->membership($student, $classroom);
        $session = $this->openRoom($classroom);

        $response = $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/token")
            ->assertOk();

        $record = AttendanceRecord::query()->firstOrFail();

        $this->assertSame($record->id, $response->json('data.attendance.id'));

        $this->assertSame($classroom->id, $record->classroom_id);
        $this->assertSame($session->id, $record->call_session_id);
        $this->assertSame($student->id, $record->user_id);
        $this->assertSame(now()->toDateString(), $record->attended_on->toDateString());
        $this->assertNull($record->left_at);
        $this->assertSame($classroom->id, $response->json('data.attendance.classroom_id'));
    }

    public function test_heartbeats_and_leaving_update_the_same_record(): void
    {
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create();
        $this->membership($student, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $record = AttendanceRecord::query()->firstOrFail();
        $started = $record->last_seen_at;

        $this->travel(2)->minutes();

        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/attendance/{$record->id}/ping")
            ->assertOk();

        $this->assertTrue($record->fresh()->last_seen_at->greaterThan($started));

        $this->travel(1)->minutes();

        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/attendance/{$record->id}/leave")
            ->assertOk();

        $this->assertNotNull($record->fresh()->left_at);

        // The duration is calculated from timestamps, so allow a one second difference.
        $this->assertEqualsWithDelta(180, $record->fresh()->seconds(), 1);
    }

    public function test_another_student_cannot_touch_the_record(): void
    {
        $student = User::factory()->student()->create();
        $classmate = User::factory()->student()->create();
        $classroom = Classroom::factory()->create();
        $this->membership($student, $classroom);
        $this->membership($classmate, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();
        $record = AttendanceRecord::query()->firstOrFail();

        $this->actingAs($classmate)
            ->postJson("/classes/{$classroom->id}/call/attendance/{$record->id}/leave")
            ->assertForbidden();
    }

    public function test_the_host_token_does_not_create_attendance(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);

        $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/call/token")
            ->assertOk()
            ->assertJsonPath('data.attendance', null);

        $this->assertDatabaseCount('attendance_records', 0);
    }

    public function test_rejoining_keeps_the_same_attendance_row_for_the_session(): void
    {
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create();
        $this->membership($student, $classroom);
        $session = $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();
        $first = AttendanceRecord::query()->firstOrFail();
        $joined = $first->joined_at;

        $this->travelTo($joined->copy()->addMinutes(2));

        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/attendance/{$first->id}/leave")
            ->assertOk();

        $this->travelTo($joined->copy()->addMinutes(5));

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $record = $first->fresh();

        $this->assertSame(1, AttendanceRecord::query()->count());
        $this->assertSame($first->id, $record->id);
        $this->assertSame($session->id, $record->call_session_id);
        $this->assertTrue($record->joined_at->equalTo($joined));
        $this->assertNull($record->left_at);
        $this->assertSame(120, $record->present_seconds);
        $this->assertSame(120, $record->seconds());
    }

    public function test_a_waiting_student_is_attached_when_the_instructor_opens_the_class(): void
    {
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create();
        $this->membership($student, $classroom);

        // The student cannot get a call token before the instructor opens a session.
        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/token")
            ->assertForbidden();

        $this->assertDatabaseCount('attendance_records', 0);
        $this->assertDatabaseCount('call_sessions', 0);

        $session = $this->openRoom($classroom);

        $attached = $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/session/touch")
            ->assertOk()
            ->assertJsonPath('data.live', true);

        $record = AttendanceRecord::query()->firstOrFail();

        $this->assertSame($record->id, $attached->json('data.attendance.id'));
        $this->assertSame($session->id, $record->call_session_id);
    }

    public function test_ending_the_class_closes_open_attendance_and_a_late_ping_does_not_reopen_it(): void
    {
        Http::fake(['*' => Http::response(null, 404)]);

        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();
        $record = AttendanceRecord::query()->firstOrFail();

        $this->travel(2)->minutes();

        $this->actingAs($instructor)
            ->postJson("/classes/{$classroom->id}/call/session/end")
            ->assertOk();

        $closed = $record->fresh();

        $this->assertNotNull($closed->left_at);
        $this->assertSame(120, $closed->present_seconds);

        $this->travel(5)->minutes();

        $this->actingAs($student)
            ->postJson("/classes/{$classroom->id}/call/attendance/{$record->id}/ping")
            ->assertOk();

        $this->assertNotNull($record->fresh()->left_at);
        $this->assertSame(120, $record->fresh()->present_seconds);
    }

    public function test_the_instructor_class_page_shows_the_attendance_summary(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $absent = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->membership($absent, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('attendance.date', now()->toDateString())
                ->where('attendance.present', 1)
                ->where('attendance.absent', 1)
            );
    }

    public function test_attendance_downloads_as_excel(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $response = $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance/export/xlsx?date=".now()->toDateString())
            ->assertOk();

        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_attendance_downloads_as_pdf(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $response = $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance/export/pdf?date=".now()->toDateString())
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_only_the_class_instructor_can_export_attendance(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->student()->create();
        $this->membership($student, $classroom);

        $this->actingAs($student)
            ->get("/instructor/classes/{$classroom->id}/attendance/export/xlsx")
            ->assertForbidden();
    }

    public function test_the_instructor_gets_a_full_attendance_page(): void
    {
        $instructor = User::factory()->instructor()->create();

        // Names are chosen so the sorted register order is predictable.
        $student = User::factory()->student()->create(['name' => 'Ana Alvarez']);
        $absent = User::factory()->student()->create(['name' => 'Zoe Zhang']);
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->membership($absent, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Attendance')
                ->where('classroom.id', $classroom->id)
                ->where('report.date', now()->toDateString())
                ->where('report.present', 1)
                ->where('report.absent', 1)
                ->where('report.total', 2)
                ->has('report.rows.data', 2)
                ->where('report.rows.data.0.status', 'Present')
                ->where('report.rows.data.1.status', 'Absent')
                ->where('report.rows.data.0.duration_seconds', 0)

            );
    }

    public function test_the_register_can_look_at_another_day(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->openRoom($classroom);

        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $yesterday = now()->subDay()->toDateString();

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance?date={$yesterday}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('report.date', $yesterday)
                ->where('report.present', 0)
                ->where('report.absent', 1)
                ->where('report.rows.data.0.status', 'Absent')
            );

        // An invalid date falls back to today.
        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance?date=2026-02-30")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('report.date', now()->toDateString()));
    }

    public function test_the_register_belongs_to_the_instructor_of_that_class(): void
    {
        $owner = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $owner->id]);
        $this->membership($student, $classroom);

        $this->actingAs($other)
            ->get("/instructor/classes/{$classroom->id}/attendance")
            ->assertForbidden();

        $this->actingAs($student)
            ->get("/instructor/classes/{$classroom->id}/attendance")
            ->assertForbidden();
    }

    public function test_session_mode_opens_even_before_any_session_was_held(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance?mode=session")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('mode', 'session')
                ->where('report.mode', 'session')
                ->has('sessions', 0)
            );
    }

    public function test_the_register_can_be_printed_per_session(): void
    {
        Http::fake(['*' => Http::response(null, 404)]);

        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create(['name' => 'Ana Alvarez']);
        $other = User::factory()->student()->create(['name' => 'Zoe Zhang']);
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->membership($other, $classroom);

        $first = $this->openRoom($classroom);
        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();
        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/call/session/end")->assertOk();

        $second = $this->openRoom($classroom);
        $this->actingAs($other)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance?mode=session&session_id={$first->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('mode', 'session')
                ->where('report.mode', 'session')
                ->where('report.session.id', $first->id)
                ->where('report.present', 1)
                ->where('report.absent', 1)
                ->where('report.rows.data.0.status', 'Present')
                ->where('report.rows.data.1.status', 'Absent')
                ->has('sessions', 2)
            );

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance/export/pdf?mode=session&session_id={$second->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance/export/xlsx?mode=session&session_id={$second->id}")
            ->assertOk();
    }

    public function test_aggregate_attendance_covers_every_session_held(): void
    {
        Http::fake(['*' => Http::response(null, 404)]);

        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create(['name' => 'Ana Alvarez']);
        $other = User::factory()->student()->create(['name' => 'Zoe Zhang']);
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);
        $this->membership($other, $classroom);

        $this->openRoom($classroom);
        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();
        $this->actingAs($instructor)->postJson("/classes/{$classroom->id}/call/session/end")->assertOk();

        $this->openRoom($classroom);
        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();
        $this->actingAs($other)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance?mode=aggregate")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('mode', 'aggregate')
                ->where('report.mode', 'aggregate')
                ->where('report.total_sessions', 2)
                ->where('report.rows.data.0.sessions_attended', 2)
                ->where('report.rows.data.0.rate', 100)
                ->where('report.rows.data.1.sessions_attended', 1)
                ->where('report.rows.data.1.rate', 50)
            );

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance/export/pdf?mode=aggregate")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance/export/xlsx?mode=aggregate")
            ->assertOk();
    }

    public function test_the_school_id_is_shown_in_the_student_username_when_enabled(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create(['name' => 'Ana Alvarez']);
        $classroom = Classroom::factory()->create([
            'instructor_id' => $instructor->id,
            'requires_school_id' => true,
            'school_id_label' => 'Student ID',
        ]);
        $membership = $this->membershipFor($student, $classroom);
        $membership->forceFill(['school_id' => 'SCH-123'])->save();
        $this->openRoom($classroom);
        $this->actingAs($student)->postJson("/classes/{$classroom->id}/call/token")->assertOk();

        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->id}/attendance")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('report.rows.data.0.name', 'Ana Alvarez')
                ->where('report.rows.data.0.display_name', 'Ana Alvarez (SCH-123)')
                ->where('report.rows.data.0.school_id', 'SCH-123')
            );

        $this->actingAs($instructor)
            ->get("/classes/{$classroom->id}/call")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('students.0.display_name', 'Ana Alvarez (SCH-123)')
                ->where('students.0.school_id', 'SCH-123')
            );
    }

    public function test_the_call_page_links_the_host_to_the_register_and_nobody_else(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->id]);
        $this->membership($student, $classroom);

        $this->actingAs($instructor)
            ->get("/classes/{$classroom->id}/call")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('canSeeAttendance', true)
            );

        $this->actingAs($student)
            ->get("/classes/{$classroom->id}/call")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('canSeeAttendance', false));
    }
}
