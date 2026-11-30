<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The learning layer: a concept graph per course, what each student knows of
 * it, and the final assessment the AI writes when a course is finished.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_nodes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->cascadeOnDelete();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->json('keywords')->nullable();
            $table->string('kind', 24)->default('lesson');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['course_id', 'lesson_id']);
            $table->index(['course_id', 'position']);
        });

        Schema::create('knowledge_edges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('source_id')->constrained('knowledge_nodes')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('knowledge_nodes')->cascadeOnDelete();
            $table->string('relation', 24)->default('follows');
            $table->decimal('weight', 4, 2)->default(1);
            $table->timestamps();

            $table->unique(['source_id', 'target_id', 'relation']);
            $table->index(['course_id', 'relation']);
        });

        Schema::create('student_knowledge_states', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('knowledge_node_id')->constrained('knowledge_nodes')->cascadeOnDelete();
            $table->unsignedTinyInteger('mastery')->default(0);
            $table->string('status', 16)->default('learning')->index();
            $table->unsignedInteger('evidence_count')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_assessed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'knowledge_node_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('course_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('status', 16)->default('generating')->index();
            $table->json('questions')->nullable();
            $table->unsignedSmallInteger('total_questions')->default(0);
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedTinyInteger('percent')->nullable();
            $table->text('summary')->nullable();
            $table->json('weaknesses')->nullable();
            $table->json('strengths')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'course_id']);
            $table->index(['course_id', 'status']);
        });

        Schema::create('course_assessment_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_assessment_id')->constrained('course_assessments')->cascadeOnDelete();
            $table->unsignedSmallInteger('question_index');
            $table->string('question_id', 32);
            $table->unsignedTinyInteger('answer_index')->nullable();
            $table->boolean('is_correct')->default(false);
            $table->string('concept')->nullable();
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete();
            $table->text('feedback')->nullable();
            $table->timestamps();

            $table->unique(['course_assessment_id', 'question_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_assessment_answers');
        Schema::dropIfExists('course_assessments');
        Schema::dropIfExists('student_knowledge_states');
        Schema::dropIfExists('knowledge_edges');
        Schema::dropIfExists('knowledge_nodes');
    }
};
