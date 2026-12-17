<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AssignmentSubmissionStatus;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Creates and updates assignments and stores student submissions. This service writes assignments and submissions to the database. It also stores uploaded files on the media disk. */
class AssignmentService
{
    public function __construct(
        private readonly ClassNotifier $notifier,
    ) {}

    /**
     * Creates an assignment for a classroom, a course, or both. A classroom assignment also records the course of the classroom for grouping. If no classroom is given, the assignment applies to students enrolled in the course. This method writes the assignment to the database and stores an uploaded handout file if one is given.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(
        User $instructor,
        ?Classroom $classroom,
        ?Course $course,
        array $data,
        ?UploadedFile $file = null,
    ): Assignment {
        $assignment = Assignment::query()->create([
            'classroom_id' => $classroom?->getKey(),
            'course_id' => $course?->getKey() ?? $classroom?->course_id,
            'lesson_id' => $data['lesson_id'] ?? null,
            'created_by' => $instructor->getKey(),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'due_at' => $data['due_at'] ?? null,
            'max_points' => $data['max_points'] ?? 100,
        ]);

        if ($file !== null) {
            $this->storeHandout($assignment, $file);
        }

        $assignment = $assignment->refresh();

        $this->notifier->assignmentPosted($assignment);

        return $assignment;
    }

    /**
     * Updates an assignment. Writes the changes to the database and stores a replacement handout file if one is given.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Assignment $assignment, array $data, ?UploadedFile $file = null): Assignment
    {
        $assignment->update([
            'lesson_id' => $data['lesson_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'due_at' => $data['due_at'] ?? null,
            'max_points' => $data['max_points'] ?? 100,
        ]);

        if ($file !== null) {
            $this->storeHandout($assignment, $file);
        }

        return $assignment->refresh();
    }

    /** Deletes the handout file for an assignment from the media disk, if one exists. Clears the file fields on the assignment in the database. */
    public function deleteHandout(Assignment $assignment): void
    {
        if ($assignment->file_path !== null) {
            MediaDisk::of(null)->delete($assignment->file_path);
            $assignment->forceFill([
                'file_path' => null,
                'file_name' => null,
                'mime_type' => null,
                'size' => 0,
            ])->save();
        }
    }

    /**
     * Stores a student submission for an assignment, or replaces the student's existing submission. Writes the submission to the database and stores an uploaded file on the media disk if one is given. Any previous submitted file is deleted from the disk.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(User $student, Assignment $assignment, array $data, ?UploadedFile $file = null): AssignmentSubmission
    {
        $submission = $assignment->submissions()
            ->where('student_id', $student->getKey())
            ->first();

        $attributes = [
            'body' => $data['body'] ?? null,
            'status' => AssignmentSubmissionStatus::Submitted,
            'grade' => null,
            'feedback' => null,
            'submitted_at' => now(),
            'graded_at' => null,
            'graded_by' => null,
        ];

        if ($file !== null) {
            if ($submission?->file_path !== null) {
                MediaDisk::of(null)->delete($submission->file_path);
            }

            $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin';
            $path = $file->storeAs(
                $this->folder($assignment),
                'submission-'.Str::uuid().'.'.$extension,
                ['disk' => MediaDisk::name(), 'CacheControl' => 'private, max-age=2592000, immutable'],
            );

            $attributes += [
                'file_path' => $path,
                'file_name' => basename($file->getClientOriginalName()),
                'mime_type' => $this->uploadedMime($file),
                'size' => max(0, (int) $file->getSize()),
            ];
        }

        if ($submission === null) {
            $submission = new AssignmentSubmission([
                'assignment_id' => $assignment->getKey(),
                'student_id' => $student->getKey(),
            ]);
        }

        $submission->fill($attributes)->save();

        return $submission->refresh();
    }

    /**
     * Grades a submission and saves the grade, feedback, grading instructor and grading time to the database.
     *
     * @param  array{grade: int, feedback?: string|null}  $data
     */
    public function grade(User $instructor, AssignmentSubmission $submission, array $data): AssignmentSubmission
    {
        $submission->forceFill([
            'status' => AssignmentSubmissionStatus::Graded,
            'grade' => $data['grade'],
            'feedback' => $data['feedback'] ?? null,
            'graded_at' => now(),
            'graded_by' => $instructor->getKey(),
        ])->save();

        return $submission->refresh();
    }

    /** Deletes the submitted file for a submission from the media disk, if one exists. This method does not delete the submission record. */
    public function deleteFile(AssignmentSubmission $submission): void
    {
        if ($submission->file_path !== null) {
            MediaDisk::of(null)->delete($submission->file_path);
        }
    }

    /** Stores a handout file for an assignment on the media disk and saves the file details to the database. Deletes any previous handout file from the disk. */
    private function storeHandout(Assignment $assignment, UploadedFile $file): void
    {
        if ($assignment->file_path !== null) {
            MediaDisk::of(null)->delete($assignment->file_path);
        }

        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin';
        $path = $file->storeAs(
            $this->folder($assignment),
            'brief-'.Str::uuid().'.'.$extension,
            ['disk' => MediaDisk::name(), 'CacheControl' => 'private, max-age=2592000, immutable'],
        );

        $assignment->forceFill([
            'file_path' => $path,
            'file_name' => basename($file->getClientOriginalName()),
            'mime_type' => $this->uploadedMime($file),
            'size' => max(0, (int) $file->getSize()),
        ])->save();
    }

    /** Returns the server-detected MIME type of an upload, falling back to the client value when detection is unavailable. */
    private function uploadedMime(UploadedFile $file): string
    {
        $detected = $file->getMimeType();

        if (is_string($detected) && $detected !== '' && $detected !== 'application/octet-stream') {
            return $detected;
        }

        $client = $file->getClientMimeType();

        return is_string($client) && $client !== '' ? $client : 'application/octet-stream';
    }

    /** Returns the storage folder for files belonging to the assignment. Files for a classroom assignment are stored under the classroom. Other files are stored under the course. */
    private function folder(Assignment $assignment): string
    {
        $scope = $assignment->classroom_id !== null
            ? 'class-'.$assignment->classroom_id
            : 'course-'.$assignment->course_id;

        return 'assignments/'.$scope.'/'.$assignment->getKey();
    }
}
