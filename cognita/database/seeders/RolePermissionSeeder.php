<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Provisions the Spatie roles/permissions from the enums and backfills the
 * assignment for every existing account from its mirrored `role` column.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        UserRole::provisionAll();

        User::query()->chunkById(200, function ($users): void {
            foreach ($users as $user) {
                $user->syncRoles($user->role->value);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
