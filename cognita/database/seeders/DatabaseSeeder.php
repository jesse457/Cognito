<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            UserSeeder::class,
            CourseSeeder::class,
            FeaturedCourseSeeder::class,
            ClassroomSeeder::class,
            AssignmentSeeder::class,
        ]);
    }
}
