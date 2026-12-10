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

/** Creates class or course assignments and stores student submissions. */
class AssignmentService
{
    /**
     * Create an assignment for a class, a course, or both.
     *
     * A class always carries its course, so a class assignment keeps the
     * course for grouping while the null class means "everyone enrolled".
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

        return $assignment->refresh();
    }

    /** @param array<string, mixed> $data */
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

    /** @param array<string, mixed> $data */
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
                'mime_type' => $file->getClientMimeType(),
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

    /** @param array{grade: int, feedback?: string|null} $data */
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

    public function deleteFile(AssignmentSubmission $submission): void
    {
        if ($submission->file_path !== null) {
            MediaDisk::of(null)->delete($submission->file_path);
        }
    }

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
            'mime_type' => $file->getClientMimeType(),
            'size' => max(0, (int) $file->getSize()),
        ])->save();
    }

    /** Files live under the class they belong to, or the course for course work. */
    private function folder(Assignment $assignment): string
    {
        $scope = $assignment->classroom_id !== null
            ? 'class-'.$assignment->classroom_id
            : 'course-'.$assignment->course_id;

        return 'assignments/'.$scope.'/'.$assignment->getKey();
    }
}
