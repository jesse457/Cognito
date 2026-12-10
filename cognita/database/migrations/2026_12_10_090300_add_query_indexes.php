<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Query-path indexes the original schema missed.
 *
 * PostgreSQL does not index foreign keys automatically, so every
 * `instructor_id` / reverse-membership lookup below was a sequential scan
 * as those tables grew. Each index mirrors an actual WHERE/GROUP BY in
 * the codebase (dashboard counts, roster filters, attendance summaries,
 * keyword membership checks) and nothing more.
 */
return new class extends Migration
{
    /** @var array<string, list<list<string>>> */
    private array $indexes = [
        'courses' => [['instructor_id', 'status']],
        'classrooms' => [['instructor_id'], ['course_id']],
        'classroom_memberships' => [['student_id', 'classroom_id']],
        'enrollments' => [['course_id', 'payment_status']],
        'lesson_progress' => [['user_id', 'status']],
        'assignments' => [['created_by']],
        'assignment_submissions' => [['student_id', 'status']],
        'payment_transactions' => [['enrollment_id']],
        'payouts' => [['instructor_id', 'status']],
        'attendance_records' => [['user_id', 'classroom_id', 'attended_on']],
        'questions' => [['hidden_at', 'created_at']],
        'groups' => [['creator_id']],
        'post_media' => [['mediable_type', 'mediable_id', 'created_at']],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $columnsList) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($columnsList): void {
                foreach ($columnsList as $columns) {
                    $blueprint->index($columns);
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $columnsList) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($table, $columnsList): void {
                foreach ($columnsList as $columns) {
                    $blueprint->dropIndex($table.'_'.implode('_', $columns).'_index');
                }
            });
        }
    }
};
