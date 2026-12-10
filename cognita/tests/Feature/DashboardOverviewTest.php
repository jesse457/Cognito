<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_student_dashboard_carries_a_whole_account_summary(): void
    {
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get('/student')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Home')
                ->where('overview.name', $student->name)
                ->where('overview.email', $student->email)
                ->where('overview.role_label', 'Student'),
            );
    }

    public function test_the_admin_dashboard_carries_platform_totals(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->student()->count(2)->create();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Dashboard')
                ->where('counts.users', 3)
                ->where('counts.students', 2)
                ->has('recentUsers', 3),
            );
    }
}
