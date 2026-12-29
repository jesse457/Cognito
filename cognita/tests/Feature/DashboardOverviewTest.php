<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardOverviewTest extends TestCase
{
    use RefreshDatabase;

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
