<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AssignmentSubmissionStatus;
use App\Models\Assignment;
use App\Models\AssignmentDocument;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionDocument;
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
     * Creates an assignment for a classroom, a course, or both. A classroom assignment also records the course of the classroom for grouping. If no classroom is given, the assignment applies to students enrolled in the course. This method writes the assignment to the database and stores any uploaded handout documents.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function create(
        User $instructor,
        ?Classroom $classroom,
        ?Course $course,
        array $data,
        array $files = [],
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

        if ($files !== []) {
            $this->replaceHandout($assignment, $files);
        }

        $assignment = $assignment->refresh();

        $this->notifier->assignmentPosted($assignment);

        return $assignment;
    }

    /**
     * Updates an assignment. Writes the changes to the database and replaces the handout documents when new files are given.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function update(Assignment $assignment, array $data, array $files = []): Assignment
    {
        $assignment->update([
            'lesson_id' => $data['lesson_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'due_at' => $data['due_at'] ?? null,
            'max_points' => $data['max_points'] ?? 100,
        ]);

        if ($files !== []) {
            $this->replaceHandout($assignment, $files);
        }

        return $assignment->refresh();
    }

    /** Deletes all handout documents for an assignment from the media disk and database, and clears the legacy file fields on the assignment. */
    public function deleteHandout(Assignment $assignment): void
    {
        $this->clearHandout($assignment);
    }

    /**
     * Stores a student submission for an assignment, or replaces the student's existing submission. Writes the submission to the database and stores any uploaded documents on the media disk. When new files are given, previous submitted files are deleted from the disk.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function submit(User $student, Assignment $assignment, array $data, array $files = []): AssignmentSubmission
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

        if ($files !== []) {
            if ($submission !== null) {
                $this->clearSubmissionDocuments($submission);
            }

            $attributes += [
                'file_path' => null,
                'file_name' => null,
                'mime_type' => null,
                'size' => 0,
            ];
        }

        if ($submission === null) {
            $submission = new AssignmentSubmission([
                'assignment_id' => $assignment->getKey(),
                'student_id' => $student->getKey(),
            ]);
        }

        $submission->fill($attributes)->save();

        if ($files !== []) {
            $this->storeSubmissionDocuments($submission, $files);
        }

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

    /** Deletes the submitted documents for a submission from the media disk and database, without deleting the submission record. */
    public function deleteFile(AssignmentSubmission $submission): void
    {
        $this->clearSubmissionDocuments($submission);
    }

    /**
     * Replaces the handout documents for an assignment.
     *
     * @param  list<UploadedFile>  $files
     */
    private function replaceHandout(Assignment $assignment, array $files): void
    {
        $this->clearHandout($assignment);

        $first = null;

        foreach ($files as $position => $file) {
            $stored = $this->storeUploadedFile($assignment, $file, 'brief');
            $document = $assignment->documents()->create($stored + ['position' => $position]);
            $first ??= $document;
        }

        if ($first instanceof AssignmentDocument) {
            $this->syncHandoutLegacyFields($assignment, $first);
        }
    }

    /** Deletes every stored handout file and document row for an assignment and clears the legacy file columns. */
    private function clearHandout(Assignment $assignment): void
    {
        $paths = $assignment->documents()->pluck('path')->all();
        $legacyPath = $assignment->file_path;

        if ($legacyPath !== null && ! in_array($legacyPath, $paths, true)) {
            $paths[] = $legacyPath;
        }

        MediaDisk::of(null)->delete(array_values(array_filter($paths)));

        $assignment->documents()->delete();
        $assignment->forceFill([
            'file_path' => null,
            'file_name' => null,
            'mime_type' => null,
            'size' => 0,
        ])->save();
    }

    /**
     * Stores submitted documents for a submission.
     *
     * @param  list<UploadedFile>  $files
     */
    private function storeSubmissionDocuments(AssignmentSubmission $submission, array $files): void
    {
        $first = null;

        foreach ($files as $position => $file) {
            $stored = $this->storeUploadedFile($submission->assignment, $file, 'submission');
            $document = $submission->documents()->create($stored + ['position' => $position]);
            $first ??= $document;
        }

        if ($first instanceof AssignmentSubmissionDocument) {
            $this->syncSubmissionLegacyFields($submission, $first);
        }
    }

    /** Deletes every stored document and document row for a submission and clears its legacy file columns. */
    private function clearSubmissionDocuments(AssignmentSubmission $submission): void
    {
        $paths = $submission->documents()->pluck('path')->all();
        $legacyPath = $submission->file_path;

        if ($legacyPath !== null && ! in_array($legacyPath, $paths, true)) {
            $paths[] = $legacyPath;
        }

        MediaDisk::of(null)->delete(array_values(array_filter($paths)));

        $submission->documents()->delete();
        $submission->forceFill([
            'file_path' => null,
            'file_name' => null,
            'mime_type' => null,
            'size' => 0,
        ])->save();
    }

    /** Copies the first document's details onto the assignment's legacy file columns. */
    private function syncHandoutLegacyFields(Assignment $assignment, AssignmentDocument $document): void
    {
        $assignment->forceFill([
            'file_path' => $document->path,
            'file_name' => $document->name,
            'mime_type' => $document->mime_type,
            'size' => $document->size,
        ])->save();
    }

    /** Copies the first document's details onto the submission's legacy file columns. */
    private function syncSubmissionLegacyFields(AssignmentSubmission $submission, AssignmentSubmissionDocument $document): void
    {
        $submission->forceFill([
            'file_path' => $document->path,
            'file_name' => $document->name,
            'mime_type' => $document->mime_type,
            'size' => $document->size,
        ])->save();
    }

    /**
     * Stores one uploaded file on the media disk.
     *
     * @return array{path: string, name: string, mime_type: string, size: int}
     */
    private function storeUploadedFile(Assignment $assignment, UploadedFile $file, string $prefix): array
    {
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin';
        $path = $file->storeAs(
            $this->folder($assignment),
            $prefix.'-'.Str::uuid().'.'.$extension,
            ['disk' => MediaDisk::name(), 'CacheControl' => 'private, max-age=2592000, immutable'],
        );

        return [
            'path' => $path,
            'name' => basename($file->getClientOriginalName()),
            'mime_type' => $this->uploadedMime($file),
            'size' => max(0, (int) $file->getSize()),
        ];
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
