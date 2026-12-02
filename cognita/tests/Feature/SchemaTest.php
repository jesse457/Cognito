<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Cognita is a new system, not an update of an older one.
 *
 * These tests are the rule in executable form: the schema is written by a
 * single migration, and no table carries a column from a shape the product
 * does not have any more.
 */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_schema_is_written_by_one_product_migration(): void
    {
        $files = glob(database_path('migrations/*.php'));

        $this->assertSame([
            '0001_01_01_000000_create_cognita_schema.php',
        ], array_map('basename', $files));
    }

    public function test_the_schema_has_no_column_from_an_earlier_shape(): void
    {
        // Ink was never kept, and the pen belongs to one lesson, not to a row.
        $this->assertFalse(Schema::hasColumn('class_boards', 'strokes'));
        $this->assertFalse(Schema::hasColumn('call_sessions', 'strokes'));
        $this->assertFalse(Schema::hasColumn('class_boards', 'students_can_annotate'));
        $this->assertFalse(Schema::hasColumn('enrollments', 'can_draw'));

        // Enrollment is a course decision; class membership is a separate row.
        $this->assertFalse(Schema::hasColumn('enrollments', 'classroom_id'));
        $this->assertFalse(Schema::hasColumn('payment_transactions', 'classroom_id'));
        $this->assertTrue(Schema::hasColumn('payment_transactions', 'course_id'));
        $this->assertFalse(Schema::hasTable('knowledge_nodes'));
        $this->assertFalse(Schema::hasTable('course_assessments'));

        // The PDF lives in the class library; the board only points at it.
        $this->assertFalse(Schema::hasColumn('class_boards', 'document_path'));
        $this->assertFalse(Schema::hasColumn('class_boards', 'document_name'));
        $this->assertFalse(Schema::hasColumn('class_boards', 'document_pages'));

        $this->assertTrue(Schema::hasColumn('class_boards', 'document_id'));
        $this->assertTrue(Schema::hasColumn('class_documents', 'pages'));

        // Card money is a Stripe sale; withdrawals move the instructor's share.
        $this->assertTrue(Schema::hasColumn('payment_transactions', 'merchant_reference'));
        $this->assertFalse(Schema::hasColumn('payment_transactions', 'provider'));
        $this->assertTrue(Schema::hasColumns('payouts', [
            'instructor_id',
            'amount_cents',
            'currency',
            'status',
            'reference',
            'paid_at',
        ]));
        $this->assertFalse(Schema::hasColumn('users', 'momo_phone'));
        $this->assertTrue(Schema::hasColumn('users', 'stripe_account_id'));

        // A verdict is typed data, not a string that happens to contain JSON.
        $this->assertTrue(Schema::hasColumns('moderation_flags', [
            'risk',
            'decision',
            'status',
            'labels',
            'reasons',
            'snapshot',
            'reviewed_at',
        ]));
        $this->assertFalse(Schema::hasColumn('moderation_flags', 'provider_risk'));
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
            'groups',
            'group_members',
            'questions',
            'answers',
            'question_votes',
            'answer_votes',
            'polls',
            'poll_options',
            'poll_responses',
            'call_seats',
            'post_media',
            'post_embeddings',
            'moderation_flags',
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
