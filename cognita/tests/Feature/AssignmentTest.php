<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AssignmentSubmissionStatus;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tests cover assignments for classes and courses, student submissions, and instructor grading. */
class AssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function assignmentFor(Classroom $classroom): Assignment
    {
        return Assignment::query()->create([
            'classroom_id' => $classroom->getKey(),
            'course_id' => $classroom->course_id,
            'created_by' => $classroom->instructor_id,
            'title' => 'Momentum worksheet',
            'description' => 'Answer the three questions.',
            'instructions' => 'Show your working.',
            'due_at' => now()->addWeek(),
            'max_points' => 20,
        ]);
    }

    public function test_an_instructor_creates_an_assignment_for_their_class(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->getKey(),
                'title' => 'Momentum worksheet',
                'description' => 'Answer the three questions.',
                'instructions' => 'Show your working.',
                'max_points' => 20,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('assignments', [
            'classroom_id' => $classroom->getKey(),
            'created_by' => $instructor->getKey(),
            'title' => 'Momentum worksheet',
            'max_points' => 20,
        ]);

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Assignments')
                ->has('assignments.data', 1)
                ->where('assignments.data.0.title', 'Momentum worksheet')
            );
    }

    public function test_an_instructor_attaches_a_brief_that_the_class_can_download(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->getKey(),
                'title' => 'Momentum worksheet',
                'max_points' => 20,
                'file' => UploadedFile::fake()->create('worksheet.pdf', 12, 'application/pdf'),
            ])
            ->assertRedirect();

        $assignment = Assignment::query()->firstOrFail();

        $this->assertNotNull($assignment->file_path);
        $this->assertSame('worksheet.pdf', $assignment->file_name);
        Storage::disk('local')->assertExists($assignment->file_path);

        $this->actingAs($instructor)
            ->get(route('instructor.classes.show', ['classroom' => $classroom]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assignments.data', 1)
                ->where('assignments.data.0.file_name', 'worksheet.pdf')
                ->where('assignments.total', 1)
            );

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assignment.file_name', 'worksheet.pdf')
                ->where('assignment.has_file', true)
            );

        $this->actingAs($student)
            ->get(route('student.assignments.brief', ['assignment' => $assignment]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=worksheet.pdf');

        $this->actingAs($student)
            ->get(route('student.assignments.brief', ['assignment' => $assignment, 'download' => 1]))
            ->assertOk()
            ->assertDownload('worksheet.pdf');
    }

    public function test_an_instructor_and_student_can_attach_multiple_documents(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->getKey(),
                'title' => 'Multi-file worksheet',
                'max_points' => 20,
                'files' => [
                    UploadedFile::fake()->create('worksheet.pdf', 12, 'application/pdf'),
                    UploadedFile::fake()->createWithContent('notes.txt', 'Read chapter one.'),
                ],
            ])
            ->assertRedirect();

        $assignment = Assignment::query()->firstOrFail();
        $assignment->load('documents');

        $this->assertCount(2, $assignment->documents);
        $this->assertSame('worksheet.pdf', $assignment->file_name);
        $this->assertSame('worksheet.pdf', $assignment->documents[0]->name);
        $this->assertSame('notes.txt', $assignment->documents[1]->name);

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assignment.documents', 2)
                ->where('assignment.documents.0.file_name', 'worksheet.pdf')
                ->where('assignment.documents.1.file_name', 'notes.txt')
            );

        $this->actingAs($student)
            ->get(route('student.assignments.documents.show', [
                'assignment' => $assignment,
                'document' => $assignment->documents[1]->getKey(),
            ]))
            ->assertOk()
            ->assertDownload('notes.txt');

        $this->actingAs($student)
            ->post(route('student.assignments.submit', ['assignment' => $assignment]), [
                'body' => 'My work is attached.',
                'files' => [
                    UploadedFile::fake()->image('graph.png', 20, 20),
                    UploadedFile::fake()->create('explanation.pdf', 10, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('student.assignments.show', ['assignment' => $assignment]));

        $submission = AssignmentSubmission::query()->firstOrFail();
        $submission->load('documents');

        $this->assertCount(2, $submission->documents);
        $this->assertSame('graph.png', $submission->file_name);
        $this->assertSame('application/pdf', $submission->documents[1]->mime_type);

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('submissions.0.documents', 2)
                ->where('submissions.0.documents.0.file_name', 'graph.png')
            );

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.submissions.documents.show', [
                'assignment' => $assignment,
                'submission' => $submission,
                'document' => $submission->documents[1]->getKey(),
            ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_assignment_images_and_pdfs_render_inline_for_students_and_instructors(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->getKey(),
                'title' => 'Graphing task',
                'max_points' => 10,
                'file' => UploadedFile::fake()->create('worksheet.pdf', 12, 'application/pdf'),
            ])
            ->assertRedirect();

        $assignment = Assignment::query()->firstOrFail();

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assignment.mime_type', 'application/pdf')
                ->where('assignment.preview_kind', 'pdf')
            );

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assignment.mime_type', 'application/pdf')
                ->where('assignment.preview_kind', 'pdf')
            );

        $this->actingAs($student)
            ->get(route('student.assignments.brief', ['assignment' => $assignment]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.brief', ['assignment' => $assignment]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($student)
            ->post(route('student.assignments.submit', ['assignment' => $assignment]), [
                'body' => 'My graph is attached.',
                'file' => UploadedFile::fake()->image('graph.png', 20, 20),
            ])
            ->assertRedirect(route('student.assignments.show', ['assignment' => $assignment]));

        $submission = AssignmentSubmission::query()->firstOrFail();

        $this->assertSame('image/png', $submission->mime_type);

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('submission.mime_type', 'image/png')
                ->where('submission.preview_kind', 'image')
            );

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('submissions.0.mime_type', 'image/png')
                ->where('submissions.0.preview_kind', 'image')
            );

        $this->actingAs($student)
            ->get(route('student.assignments.file', ['assignment' => $assignment]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename=graph.png');

        $this->actingAs($student)
            ->get(route('student.assignments.file', ['assignment' => $assignment, 'download' => 1]))
            ->assertOk()
            ->assertDownload('graph.png');

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.submissions.file', [
                'assignment' => $assignment,
                'submission' => $submission,
            ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename=graph.png');

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.submissions.file', [
                'assignment' => $assignment,
                'submission' => $submission,
                'download' => 1,
            ]))
            ->assertOk()
            ->assertDownload('graph.png');
    }

    public function test_non_previewable_assignment_files_are_always_downloaded(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->getKey(),
                'title' => 'Reading notes',
                'max_points' => 10,
                'file' => UploadedFile::fake()->createWithContent('notes.html', '<script>alert(1)</script>'),
            ])
            ->assertRedirect();

        $assignment = Assignment::query()->firstOrFail();

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assignment.preview_kind', null)
                ->where('assignment.has_file', true)
            );

        $this->actingAs($student)
            ->get(route('student.assignments.brief', ['assignment' => $assignment]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('Content-Disposition', 'attachment; filename=notes.html')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_live_call_panel_can_create_an_assignment_without_leaving_the_call(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey()]);

        $this->actingAs($instructor)
            ->postJson(route('instructor.assignments.store'), [
                'classroom_id' => $classroom->getKey(),
                'title' => 'Exit ticket',
                'description' => 'One question before you leave.',
                'max_points' => 5,
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Exit ticket')
            ->assertJsonPath('data.classroom', $classroom->name)
            ->assertJsonPath('data.id', Assignment::query()->value('id'));

        $this->assertDatabaseHas('assignments', [
            'classroom_id' => $classroom->getKey(),
            'created_by' => $instructor->getKey(),
            'title' => 'Exit ticket',
        ]);
    }

    public function test_an_unsubmitted_assignment_is_a_task_on_the_student_dashboard(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $assignment = $this->assignmentFor($classroom);

        $this->actingAs($student)
            ->get('/student')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Home')
                ->has('learning.tasks', 1)
                ->where('learning.tasks.0.kind', 'assignment')
                ->where('learning.tasks.0.label', $assignment->title)
            );
    }

    public function test_an_instructor_can_set_a_course_wide_assignment_without_a_class(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->create(['instructor_id' => $instructor->getKey()]);
        $student = User::factory()->student()->create();
        Enrollment::factory()->create([
            'course_id' => $course->getKey(),
            'student_id' => $student->getKey(),
        ]);

        $this->actingAs($instructor)
            ->post(route('instructor.assignments.store'), [
                'course_id' => $course->getKey(),
                'title' => 'Course reflection',
                'max_points' => 10,
            ])
            ->assertRedirect();

        $assignment = Assignment::query()->firstOrFail();

        $this->assertNull($assignment->classroom_id);
        $this->assertSame($course->getKey(), $assignment->course_id);

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Assignments')
                ->has('assignments.data', 1)
                ->where('assignments.data.0.title', 'Course reflection')
                ->where('assignments.data.0.audience', $course->title)
            );

        $this->actingAs($student)
            ->get(route('student.assignments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Assignments')
                ->has('assignments.data', 1)
                ->where('assignments.data.0.title', 'Course reflection')
                ->where('assignments.data.0.audience', $course->title)
            );

        $this->actingAs($student)
            ->post(route('student.assignments.submit', ['assignment' => $assignment]), [
                'body' => 'My reflection.',
            ])
            ->assertRedirect(route('student.assignments.show', ['assignment' => $assignment]));

        $this->assertDatabaseHas('assignment_submissions', [
            'assignment_id' => $assignment->getKey(),
            'student_id' => $student->getKey(),
            'body' => 'My reflection.',
        ]);
    }

    public function test_a_student_cannot_submit_after_the_due_date(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $assignment = $this->assignmentFor($classroom);
        $assignment->forceFill(['due_at' => now()->subMinute()])->save();

        $this->actingAs($student)
            ->post(route('student.assignments.submit', ['assignment' => $assignment]), [
                'body' => 'Too late.',
            ])
            ->assertSessionHasErrors('body');

        $this->assertDatabaseMissing('assignment_submissions', [
            'assignment_id' => $assignment->getKey(),
            'student_id' => $student->getKey(),
        ]);
    }

    public function test_a_student_not_enrolled_in_the_course_cannot_open_a_course_assignment(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->create(['instructor_id' => $instructor->getKey()]);
        $assignment = Assignment::query()->create([
            'classroom_id' => null,
            'course_id' => $course->getKey(),
            'created_by' => $instructor->getKey(),
            'title' => 'Course reflection',
            'max_points' => 10,
        ]);
        $outsider = User::factory()->student()->create();

        $this->actingAs($outsider)
            ->get(route('student.assignments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Assignments')
                ->has('assignments.data', 0)
            );

        $this->actingAs($outsider)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertForbidden();

        $this->actingAs($outsider)
            ->post(route('student.assignments.submit', ['assignment' => $assignment]), [
                'body' => 'Not enrolled.',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('assignment_submissions', [
            'assignment_id' => $assignment->getKey(),
            'student_id' => $outsider->getKey(),
        ]);
    }

    public function test_the_class_page_only_lists_assignments_for_that_class(): void
    {
        $classroom = Classroom::factory()->create();
        $other = Classroom::factory()->create();
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $this->membershipFor($student, $other);
        $mine = $this->assignmentFor($classroom);
        $this->assignmentFor($other);

        $this->actingAs($student)
            ->get(route('student.classes.show', ['classroom' => $classroom->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Classroom')
                ->has('assignments.data', 1)
                ->where('assignments.data.0.id', $mine->getKey())
            );
    }

    public function test_a_student_in_the_class_sees_and_submits_an_assignment(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $assignment = $this->assignmentFor($classroom);

        $this->actingAs($student)
            ->get(route('student.assignments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Assignments')
                ->has('assignments.data', 1)
                ->where('assignments.data.0.title', 'Momentum worksheet')
                ->where('stats.total', 1)
                ->where('stats.submitted', 0)
            );

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Assignment')
                ->where('assignment.title', 'Momentum worksheet')
                ->where('assignment.instructions', 'Show your working.')
            );

        $this->actingAs($student)
            ->post(route('student.assignments.submit', ['assignment' => $assignment]), [
                'body' => 'Momentum is mass times velocity.',
            ])
            ->assertRedirect(route('student.assignments.show', ['assignment' => $assignment]));

        $this->assertDatabaseHas('assignment_submissions', [
            'assignment_id' => $assignment->getKey(),
            'student_id' => $student->getKey(),
            'body' => 'Momentum is mass times velocity.',
            'status' => 'submitted',
        ]);

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('submission.body', 'Momentum is mass times velocity.')
                ->where('submission.status', 'submitted')
            );
    }

    public function test_a_student_outside_the_class_cannot_open_or_submit_the_assignment(): void
    {
        $classroom = Classroom::factory()->create();
        $assignment = $this->assignmentFor($classroom);
        $outsider = User::factory()->student()->create();

        $this->actingAs($outsider)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertForbidden();

        $this->actingAs($outsider)
            ->post(route('student.assignments.submit', ['assignment' => $assignment]), [
                'body' => 'Not in this class.',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('assignment_submissions', [
            'assignment_id' => $assignment->getKey(),
            'student_id' => $outsider->getKey(),
        ]);
    }

    public function test_the_class_instructor_grades_the_submission_and_the_student_sees_it(): void
    {
        $classroom = Classroom::factory()->create();
        $instructor = $classroom->instructor()->firstOrFail();
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $assignment = $this->assignmentFor($classroom);
        $submission = AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->getKey(),
            'student_id' => $student->getKey(),
            'body' => 'Momentum is mass times velocity.',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAs($instructor)
            ->patch(route('instructor.assignments.submissions.grade', [
                'assignment' => $assignment,
                'submission' => $submission,
            ]), [
                'grade' => 18,
                'feedback' => 'Clear and correct.',
            ])
            ->assertRedirect();

        $submission->refresh();

        $this->assertSame(AssignmentSubmissionStatus::Graded, $submission->status);
        $this->assertSame(18, $submission->grade);
        $this->assertSame('Clear and correct.', $submission->feedback);
        $this->assertSame($instructor->getKey(), $submission->graded_by);

        $this->actingAs($student)
            ->get(route('student.assignments.show', ['assignment' => $assignment]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('submission.status', 'graded')
                ->where('submission.grade', 18)
                ->where('submission.feedback', 'Clear and correct.')
            );
    }

    public function test_another_instructor_cannot_grade_the_submission(): void
    {
        $classroom = Classroom::factory()->create();
        $student = User::factory()->student()->create();
        $this->membershipFor($student, $classroom);
        $assignment = $this->assignmentFor($classroom);
        $submission = AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->getKey(),
            'student_id' => $student->getKey(),
            'body' => 'Answer.',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $other = User::factory()->instructor()->create();

        $this->actingAs($other)
            ->patch(route('instructor.assignments.submissions.grade', [
                'assignment' => $assignment,
                'submission' => $submission,
            ]), [
                'grade' => 20,
            ])
            ->assertForbidden();

        $this->assertNull($submission->fresh()->grade);
        $this->assertSame(AssignmentSubmissionStatus::Submitted, $submission->fresh()->status);
    }

    public function test_assignment_creation_happens_in_a_modal_not_a_page(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create([
            'instructor_id' => $instructor->getKey(),
            'course_id' => null,
        ]);

        // Assignment creation uses a modal on the assignments index and class page.
        // The old create page route returns 404.
        $this->actingAs($instructor)
            ->get("/instructor/classes/{$classroom->getKey()}/assignments/new")
            ->assertNotFound();

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Assignments')
                ->has('classrooms', 1)
                ->where('classrooms.0.id', $classroom->getKey()),
            );
    }

    public function test_the_assignments_index_filters_by_class_and_due_state(): void
    {
        $instructor = User::factory()->instructor()->create();
        $classroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey(), 'course_id' => null]);
        $otherClassroom = Classroom::factory()->create(['instructor_id' => $instructor->getKey(), 'course_id' => null]);

        $overdue = Assignment::query()->create([
            'classroom_id' => $classroom->getKey(), 'created_by' => $instructor->getKey(),
            'title' => 'Overdue set', 'due_at' => now()->subDay(), 'max_points' => 10,
        ]);
        Assignment::query()->create([
            'classroom_id' => $otherClassroom->getKey(), 'created_by' => $instructor->getKey(),
            'title' => 'Other class set', 'due_at' => now()->subDay(), 'max_points' => 10,
        ]);
        Assignment::query()->create([
            'classroom_id' => $classroom->getKey(), 'created_by' => $instructor->getKey(),
            'title' => 'Future set', 'due_at' => now()->addWeek(), 'max_points' => 10,
        ]);

        $this->actingAs($instructor)
            ->get(route('instructor.assignments.index', ['classroom_id' => $classroom->getKey(), 'due' => 'overdue']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Assignments')
                ->has('assignments.data', 1)
                ->where('assignments.data.0.id', $overdue->getKey())
                ->where('filters.due', 'overdue'),
            );
    }
}
