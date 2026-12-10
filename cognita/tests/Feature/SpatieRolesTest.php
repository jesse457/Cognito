<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Authorization runs on Spatie roles/permissions now.
 *
 * The `users.role` column remains as an indexed mirror of the single
 * assigned role; these tests pin both directions of that sync plus the
 * permission matrix the policies consult via can().
 */
class SpatieRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_users_get_the_spatie_role_for_their_column(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();

        $this->assertTrue($instructor->fresh()->hasRole(UserRole::Instructor->value));
        $this->assertTrue($student->fresh()->hasRole(UserRole::Student->value));
        $this->assertTrue($admin->fresh()->hasRole(UserRole::Admin->value));

        $this->assertTrue($instructor->isInstructor());
        $this->assertFalse($instructor->isStudent());
    }

    public function test_permissions_match_the_role_matrix(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();

        $this->assertTrue($instructor->can(Permission::ManageCourses->value));
        $this->assertTrue($instructor->can(Permission::ManageCurriculum->value));
        $this->assertTrue($instructor->can(Permission::UseAssistant->value));
        $this->assertTrue($instructor->hasPermission(Permission::ConfirmPayments));

        $this->assertTrue($student->can(Permission::Learn->value));
        $this->assertFalse($student->can(Permission::ManageCourses->value));

        $this->assertTrue($admin->can(Permission::ViewAdminConsole->value));
        $this->assertTrue($admin->can(Permission::ManageUsers->value));
        $this->assertFalse($admin->can(Permission::Learn->value));
    }

    public function test_assigning_a_spatie_role_mirrors_into_the_role_column(): void
    {
        $student = User::factory()->student()->create();

        $student->syncRoles(UserRole::Instructor->provision());

        $this->assertSame(UserRole::Instructor, $student->fresh()->role);
        $this->assertTrue($student->fresh()->can(Permission::ManageCourses->value));
        $this->assertTrue($student->fresh()->isInstructor());
    }

    public function test_changing_the_role_column_syncs_the_spatie_role(): void
    {
        $student = User::factory()->student()->create();

        $student->update(['role' => UserRole::Admin]);

        $this->assertTrue($student->fresh()->hasRole(UserRole::Admin->value));
        $this->assertTrue($student->fresh()->can(Permission::ViewAdminConsole->value));
    }

    public function test_provisioning_is_idempotent_and_counts_permissions(): void
    {
        UserRole::provisionAll();
        UserRole::provisionAll();

        $this->assertSame(3, Role::query()->count());
        $this->assertSame(
            count(UserRole::Instructor->permissions()),
            Role::findByName(UserRole::Instructor->value)->permissions()->count(),
        );
    }

    public function test_role_gate_uses_spatie_roles(): void
    {
        $student = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($student)->get('/admin')->assertForbidden();
        $this->actingAs($student)->get('/student/assistant')->assertOk();

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/student/assistant')->assertForbidden();
    }
}
