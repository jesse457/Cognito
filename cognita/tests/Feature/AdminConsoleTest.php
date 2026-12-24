<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminConsoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_promotes_a_student_to_instructor(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();

        $this->actingAs($admin)
            ->from('/admin/users')
            ->patch("/admin/users/{$student->id}/role", ['role' => 'instructor'])
            ->assertRedirect('/admin/users');

        $this->assertSame(UserRole::Instructor, $student->fresh()->role);
    }

    public function test_an_admin_cannot_change_their_own_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch("/admin/users/{$admin->id}/role", ['role' => 'student'])
            ->assertForbidden();

        $this->assertSame(UserRole::Admin, $admin->fresh()->role);
    }

    public function test_the_last_admin_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create(['email' => 'second@cognita.test']);

        $this->actingAs($admin)->delete("/admin/users/{$admin->id}")->assertForbidden();
        $this->actingAs($other)
            ->from('/admin/users')
            ->delete("/admin/users/{$admin->id}")
            ->assertRedirect('/admin/users');

        $this->assertModelMissing($admin);
    }

    public function test_deleting_a_student_removes_their_memberships(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create();

        $this->membershipFor($student, $classroom);
        $this->enrollFor($student, $classroom);

        $this->actingAs($admin)
            ->from('/admin/users')
            ->delete("/admin/users/{$student->id}")
            ->assertRedirect('/admin/users');

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_the_inventory_pages_render(): void
    {
        $admin = User::factory()->admin()->create();
        Course::factory()->create();
        Classroom::factory()->create();

        $this->actingAs($admin)->get('/admin/courses')->assertOk();
        $this->actingAs($admin)->get('/admin/classrooms')->assertOk();
        $this->actingAs($admin)->get('/admin/users')->assertOk();
    }

    public function test_the_inventory_lists_paginate_and_filter_on_the_server(): void
    {
        $admin = User::factory()->admin()->create();

        for ($i = 1; $i <= 26; $i++) {
            Course::factory()->create(['title' => sprintf('Physics %02d', $i)]);
            Classroom::factory()->create(['name' => sprintf('Room %02d', $i)]);
        }
        Course::factory()->create(['title' => 'Chemistry']);
        Classroom::factory()->create(['name' => 'Other Hall']);

        $this->actingAs($admin)
            ->get('/admin/courses?page=2&q=physics')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Courses')
                ->has('courses.data', 1)
                ->where('courses.total', 26)
                ->where('courses.current_page', 2)
                ->where('filters.q', 'physics')
                ->where('courses.links', fn ($links): bool => collect($links)->contains(
                    fn ($link): bool => str_contains((string) ($link['url'] ?? ''), 'q=physics'),
                ))
            );

        $this->actingAs($admin)
            ->get('/admin/classrooms?page=2&q=room')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Classrooms')
                ->has('classrooms.data', 1)
                ->where('classrooms.total', 26)
                ->where('classrooms.current_page', 2)
                ->where('filters.q', 'room')
                ->where('classrooms.links', fn ($links): bool => collect($links)->contains(
                    fn ($link): bool => str_contains((string) ($link['url'] ?? ''), 'q=room'),
                ))
            );
    }
}
