<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Support\MediaDisk;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * This migration creates the full Cognita database schema.
 *
 * It creates every table, column, and key used by the application. Run
 * migrate on an empty database to create the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->users();
        $this->authSupport();
        $this->courses();
        $this->curriculum();
        $this->lessonAssessments();
        $this->courseMaterials();
        $this->classrooms();
        $this->courseEnrollments();
        $this->classroomMemberships();
        $this->studentWeaknesses();
        $this->assignments();
        $this->classDocuments();
        $this->classBoards();
        $this->callSessions();
        $this->sessionMaterials();
        $this->attendanceRecords();
        $this->payments();
        $this->payouts();
        $this->polls();
        $this->callSeats();
    }

    public function down(): void
    {
        Schema::dropIfExists('call_seats');
        Schema::dropIfExists('poll_responses');
        Schema::dropIfExists('poll_options');
        Schema::dropIfExists('polls');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('session_materials');
        Schema::dropIfExists('call_sessions');
        Schema::dropIfExists('class_boards');
        Schema::dropIfExists('class_documents');
        Schema::dropIfExists('assignment_submissions');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('student_weaknesses');
        Schema::dropIfExists('classroom_memberships');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('classrooms');
        Schema::dropIfExists('course_materials');
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('assessment_questions');
        Schema::dropIfExists('lesson_assessments');
        Schema::dropIfExists('lesson_progress');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }

    /** This method creates the users and sessions tables. */
    private function users(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('google_id')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->string('password');
            $table->text('bio')->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('avatar_disk', 32)->nullable();
            $table->rememberToken();
            $table->string('role')->default(UserRole::Student->value)->index();
            $table->string('status', 16)->default('active')->index();
            $table->string('stripe_account_id')->nullable()->index();
            $table->boolean('stripe_charges_enabled')->default(false);
            $table->boolean('stripe_payouts_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * This method creates the framework tables for password resets and
     * database notifications. The password reset table powers the forgotten
     * password broker and the instructor invitation email. The notifications
     * table stores the in-app alerts that are also broadcast over Reverb.
     */
    private function authSupport(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    /** This method creates the courses table. Each course belongs to an instructor. Classes belong to a course. */
    private function courses(): void
    {
        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 16)->default('published')->index();
            $table->boolean('is_private')->default(false)->index();
            $table->boolean('is_paid')->default(false)->index();
            $table->unsignedInteger('price_cents')->default(0);
            $table->string('currency', 3)->default('USD');
            $table->string('payment_url')->nullable();
            $table->text('payment_instructions')->nullable();
            $table->timestamps();

            $table->index(['instructor_id', 'status']);
        });
    }

    /** This method creates the sections, lessons, and lesson progress tables. These tables store the self-paced course content. */
    private function curriculum(): void
    {
        Schema::create('sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['course_id', 'position']);
        });

        Schema::create('lessons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->string('title');
            $table->string('type', 16)->default('article');
            $table->string('status', 16)->default('published')->index();
            $table->longText('content')->nullable();
            $table->string('video_url')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['section_id', 'position']);
        });

        Schema::create('lesson_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->string('status', 16)->default('not_started')->index();
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'lesson_id']);
            $table->index(['user_id', 'status']);
        });
    }

    /** This method creates the course materials table. Files are attached to one lesson. The course id is stored for scoped access checks. */
    private function courseMaterials(): void
    {
        Schema::create('course_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('path');
            $table->string('disk', 32)->default(MediaDisk::name());
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->index(['lesson_id', 'created_at']);
            $table->index(['course_id', 'created_at']);
        });
    }

    /** This method creates the classrooms table. Each class has one instructor and one join code. Students join a class through a separate membership table. */
    private function classrooms(): void
    {
        Schema::create('classrooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('name');
            $table->string('join_code', 12)->unique();
            $table->boolean('requires_school_id')->default(false);
            $table->string('school_id_label', 60)->nullable();
            $table->timestamps();

            $table->index('instructor_id');
            $table->index('course_id');
        });
    }

    /**
     * This method creates the enrollments table. An active enrollment is
     * required for course access. Free course enrollments start with payment
     * status free. Paid course enrollments start with payment status unpaid.
     * Payment status changes to paid after the instructor or Stripe confirms
     * payment.
     */
    private function courseEnrollments(): void
    {
        Schema::create('enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('active')->index();
            $table->string('payment_status', 16)->default('free')->index();
            $table->unsignedInteger('amount_paid_cents')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('enrolled_at')->useCurrent();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'student_id']);
            $table->index(['student_id', 'status']);
            $table->index(['course_id', 'payment_status']);
        });
    }

    /** This method creates the classroom memberships table. It records which students belong to each class. */
    private function classroomMemberships(): void
    {
        Schema::create('classroom_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('school_id', 120)->nullable();
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamps();

            $table->unique(['classroom_id', 'student_id']);
            $table->index(['student_id', 'classroom_id']);
        });
    }

    /**
     * This method creates the lesson assessments, assessment questions, and
     * assessment attempts tables. An instructor can write an assessment. If
     * no instructor assessment exists, the AI creates one from the lesson
     * content. The source column records who created the assessment.
     */
    private function lessonAssessments(): void
    {
        Schema::create('lesson_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_id')->unique()->constrained('lessons')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('type', 16)->default('quiz');
            $table->string('source', 16)->default('ai');
            $table->unsignedTinyInteger('pass_percent')->default(70);
            $table->timestamps();

            $table->index(['course_id', 'type']);
        });

        Schema::create('assessment_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_assessment_id')->constrained('lesson_assessments')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('type', 24)->default('multiple_choice');
            $table->text('prompt');
            $table->json('options')->nullable();
            $table->unsignedTinyInteger('correct_index')->nullable();
            $table->string('concept');
            $table->text('explanation')->nullable();
            $table->text('model_answer')->nullable();
            $table->json('key_points')->nullable();
            $table->timestamps();

            $table->index(['lesson_assessment_id', 'position']);
        });

        Schema::create('assessment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_assessment_id')->constrained('lesson_assessments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('score')->default(0);
            $table->unsignedSmallInteger('total')->default(0);
            $table->unsignedTinyInteger('percent')->default(0);
            $table->boolean('passed')->default(false)->index();
            $table->json('answers')->nullable();
            $table->json('feedback')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'lesson_assessment_id']);
        });
    }

    /**
     * This method creates the student weaknesses table. Each row stores one
     * student's mastery of one concept. Assessment attempts update this
     * table, and the tutor reads it.
     */
    private function studentWeaknesses(): void
    {
        Schema::create('student_weaknesses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete();
            $table->string('concept', 160);
            $table->unsignedTinyInteger('mastery')->default(0);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('correct')->default(0);
            $table->timestamp('last_assessed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'course_id', 'concept']);
            $table->index(['user_id', 'course_id', 'mastery']);
        });
    }

    /** This method creates the assignments and assignment submissions tables. */
    private function assignments(): void
    {
        Schema::create('assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->unsignedSmallInteger('max_points')->default(100);
            $table->timestamps();

            $table->index(['classroom_id', 'due_at']);
            $table->index(['course_id', 'due_at']);
            $table->index('created_by');
        });

        Schema::create('assignment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assignment_id')->constrained('assignments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('status', 16)->default('submitted')->index();
            $table->unsignedSmallInteger('grade')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['assignment_id', 'student_id']);
            $table->index(['student_id', 'status']);
        });

        Schema::create('assignment_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assignment_id')->constrained('assignments')->cascadeOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['assignment_id', 'position']);
        });

        Schema::create('assignment_submission_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assignment_submission_id')->constrained('assignment_submissions')->cascadeOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['assignment_submission_id', 'position'], 'assignment_sub_docs_submission_position_idx');
        });
    }

    /**
     * This method creates the payment transactions table. Each row records
     * one course payment, its amount, fee, net amount, currency, status,
     * and provider payload.
     */
    private function payments(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
            $table->string('reference')->nullable()->index();
            $table->string('merchant_reference')->unique();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('fee_cents')->default(0);
            $table->unsignedInteger('net_cents');
            $table->string('currency', 3);
            $table->string('status', 16)->default('pending')->index();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['instructor_id', 'status']);
            $table->index('enrollment_id');
        });
    }

    /**
     * This method creates the payouts table. Each row records one payout to
     * an instructor, its amount, currency, status, and payment reference.
     */
    private function payouts(): void
    {
        Schema::create('payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3);
            $table->string('status', 16)->default('pending')->index();
            $table->string('reference')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['instructor_id', 'created_at']);
            $table->index(['instructor_id', 'status']);
        });
    }

    /**
     * This method creates the class documents table. The file is stored on
     * the media disk. This table stores the document name, path, disk, page
     * count, size, and checksum.
     */
    private function classDocuments(): void
    {
        Schema::create('class_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('path');
            $table->string('disk', 32)->default(MediaDisk::name());
            $table->unsignedInteger('pages')->default(1);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('checksum', 64)->nullable();
            $table->timestamps();

            $table->index(['classroom_id', 'created_at']);
        });
    }

    /**
     * This method creates the class boards table. Each board belongs to one
     * class and stores the current document, surface, title, and page.
     * Board strokes are not stored in this table.
     */
    private function classBoards(): void
    {
        Schema::create('class_boards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->unique()->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('class_documents')->nullOnDelete();
            $table->string('surface')->default('canvas');
            $table->string('title')->nullable();
            $table->unsignedInteger('page')->default(1);
            $table->timestamps();
        });
    }

    /** This method creates the call sessions table. Each row records one live class session, its token, status, times, and the user who opened it. */
    private function callSessions(): void
    {
        Schema::create('call_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 16)->default('live');
            $table->string('token', 32)->unique();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_seen_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['classroom_id', 'ended_at']);
            $table->index(['classroom_id', 'status']);
            $table->index(['course_id', 'starts_at']);
        });
    }

    /**
     * This method creates the session materials table. It links class
     * documents to call sessions.
     */
    private function sessionMaterials(): void
    {
        Schema::create('session_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('call_session_id')->constrained('call_sessions')->cascadeOnDelete();
            $table->foreignId('class_document_id')->constrained('class_documents')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['call_session_id', 'class_document_id']);
        });
    }

    /** This method creates the attendance records table. Each row records when a user joined a call, when the user was last seen, and how long the user was present. */
    private function attendanceRecords(): void
    {
        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('call_session_id')->nullable()->constrained('call_sessions')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('school_id', 120)->nullable();
            $table->date('attended_on');
            $table->timestamp('joined_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('left_at')->nullable();
            $table->unsignedInteger('present_seconds')->default(0);
            $table->timestamps();

            $table->index(['classroom_id', 'attended_on']);
            $table->index(['user_id', 'attended_on']);
            $table->index(['user_id', 'classroom_id', 'attended_on']);
            $table->unique(['call_session_id', 'user_id']);
        });
    }

    /** This method creates the polls, poll options, and poll responses tables. */
    private function polls(): void
    {
        Schema::create('polls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('call_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('question', 240);
            $table->timestamp('ends_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['call_session_id', 'id']);
            $table->index(['classroom_id', 'created_at']);
        });

        Schema::create('poll_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->string('label', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['poll_id', 'position']);
        });

        Schema::create('poll_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('poll_option_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->timestamps();

            $table->unique(['poll_id', 'user_id']);
        });
    }

    /** This method creates the call seats table. Each row records one user's seat in one classroom. */
    private function callSeats(): void
    {
        Schema::create('call_seats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_id', 64);
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['classroom_id', 'user_id']);
            $table->index('last_seen_at');
        });
    }
};
