<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Tests cover the database schema, migrations, tables, and columns. */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_schema_is_written_by_one_product_migration(): void
    {
        $files = glob(database_path('migrations/*.php'));

        $this->assertSame([
            '0001_01_01_000000_create_cognita_schema.php',
            '0001_01_01_000001_create_permission_tables.php',
        ], array_map('basename', $files));
    }

    public function test_the_permission_tables_exist(): void
    {
        foreach (['roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "The table `{$table}` is missing.");
        }
    }

    public function test_every_table_of_the_product_is_created(): void
    {
        foreach ([
            'users',
            'sessions',
            'courses',
            'classrooms',
            'enrollments',
            'class_boards',
            'class_documents',
            'call_sessions',
            'attendance_records',
            'payment_transactions',
            'payouts',
            'polls',
            'poll_options',
            'poll_responses',
            'call_seats',
            'classroom_memberships',
            'lesson_assessments',
            'assessment_questions',
            'assessment_attempts',
            'student_weaknesses',
            'assignments',
            'assignment_submissions',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "The table `{$table}` is missing.");
        }
    }
}
