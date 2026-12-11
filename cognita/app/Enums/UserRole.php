<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Defines the three user roles supported by the application.
 *
 * The role is stored as a string column. Policies and shared Inertia props read the role through this enum. Adding a role requires a code change.
 */
enum UserRole: string
{
    case Student = 'student';
    case Instructor = 'instructor';
    case Admin = 'admin';

    /** Returns the display label for this role. */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * The capabilities this role grants before ownership checks are applied.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Student => [
                Permission::Learn,
                Permission::AskQuestions,
                Permission::UseAssistant,
            ],
            self::Instructor => [
                Permission::ManageCourses,
                Permission::ManageCurriculum,
                Permission::ManageClassrooms,
                Permission::ModerateCalls,
                Permission::ManageClassMaterials,
                Permission::ConfirmPayments,
                Permission::AskQuestions,
                Permission::UseAssistant,
            ],
            self::Admin => [
                Permission::ViewAdminConsole,
                Permission::ManageUsers,
                Permission::UseAssistant,
            ],
        };
    }

    /** Returns whether this role grants the given permission before ownership checks are applied. */
    public function allows(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Returns the roles that an administrator may assign from the users screen. */
    public static function assignable(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }

    /**
     * Returns the Spatie role for this case, with exactly the permissions returned by {@see self::permissions()}.
     *
     * If the role already exists with the expected number of permissions, it is returned unchanged. The per-save sync in {@see User} then performs one count query. Otherwise this method creates or updates the role. It writes to the database and clears the Spatie permission cache in that case.
     */
    public function provision(): Role
    {
        $role = Role::query()
            ->where('name', $this->value)
            ->where('guard_name', 'web')
            ->first();

        $expected = count($this->permissions());

        if ($role !== null && $role->permissions()->count() === $expected) {
            return $role;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role ??= Role::create(['name' => $this->value, 'guard_name' => 'web']);

        $permissions = PermissionModel::query()
            ->whereIn('name', array_map(static fn (Permission $permission): string => $permission->value, $this->permissions()))
            ->where('guard_name', 'web')
            ->get();

        foreach ($this->permissions() as $permission) {
            if (! $permissions->contains('name', $permission->value)) {
                $permissions->push(PermissionModel::create(['name' => $permission->value, 'guard_name' => 'web']));
            }
        }

        $role->syncPermissions($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    /** Provisions every role and permission declared by the enums. This method writes to the database through provision(). */
    public static function provisionAll(): void
    {
        foreach (self::cases() as $role) {
            $role->provision();
        }
    }
}
