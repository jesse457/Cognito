<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The three roles Cognita supports. Stored as a string column so a new role is
 * a code change only; policies and the shared Inertia props read it through
 * this enum.
 */
enum UserRole: string
{
    case Student = 'student';
    case Instructor = 'instructor';
    case Admin = 'admin';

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

    public function allows(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Roles an administrator may assign from the users screen. */
    public static function assignable(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }

    /**
     * The Spatie role for this enum case, provisioned with exactly the
     * permissions {@see self::permissions()} grants.
     *
     * Idempotent and cheap on the hot path: when the role already exists
     * with the right permission count it is returned untouched, so the
     * per-save sync in {@see User} costs one count query.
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

    /** Provision every role and permission pair the enums declare. */
    public static function provisionAll(): void
    {
        foreach (self::cases() as $role) {
            $role->provision();
        }
    }
}
