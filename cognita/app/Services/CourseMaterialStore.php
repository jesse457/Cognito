<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CourseMaterial;
use App\Models\Lesson;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Stores and deletes files attached to one lesson. Storing a file writes it to the media disk and creates a database record. */
final class CourseMaterialStore
{
    /** Stores an uploaded file for a lesson on the media disk and creates the material record in the database. Returns null if the lesson has no course or if storing the file fails. */
    public function store(
        UploadedFile $file,
        Lesson $lesson,
        ?User $uploader,
        ?string $title = null,
    ): ?CourseMaterial {
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin';
        $name = $title !== null && trim($title) !== ''
            ? trim($title)
            : basename($file->getClientOriginalName());
        $courseId = $lesson->section?->course_id;

        if ($courseId === null) {
            return null;
        }

        $path = $file->storeAs(
            'courses/'.$courseId.'/lessons/'.$lesson->getKey(),
            'material-'.Str::uuid().'.'.$extension,
            [
                'disk' => MediaDisk::name(),
                'CacheControl' => 'private, max-age=2592000, immutable',
            ],
        );

        if ($path === false) {
            return null;
        }

        return $lesson->materials()->create([
            'course_id' => (int) $courseId,
            'uploaded_by' => $uploader?->getKey(),
            'title' => mb_substr($name === '' ? 'Untitled lesson file' : $name, 0, 160),
            'path' => $path,
            'disk' => MediaDisk::name(),
            'mime_type' => $file->getClientMimeType(),
            'size' => max(0, (int) $file->getSize()),
        ]);
    }

    /** Deletes a lesson material file from the media disk and deletes its database record. */
    public function delete(CourseMaterial $material): void
    {
        MediaDisk::of($material->disk)->delete($material->path);

        $material->delete();
    }
}
