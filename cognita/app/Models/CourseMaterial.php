<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\MediaDisk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stores a file attached to one lesson in a course. */
class CourseMaterial extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'lesson_id',
        'uploaded_by',
        'title',
        'path',
        'disk',
        'mime_type',
        'size',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /** Returns the course relation for this course material. @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Returns the lesson relation for this course material. @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** Returns the uploader relation for this course material. @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Returns the name of the disk on which this file is stored. */
    public function mediaDisk(): string
    {
        return $this->disk ?: MediaDisk::name();
    }

    /** Returns the file size formatted for display. */
    public function sizeLabel(): string
    {
        return $this->size >= 1_048_576
            ? number_format($this->size / 1_048_576, 1).' MB'
            : number_format($this->size / 1024, 0).' KB';
    }

    /** Returns the kind of this file for preview purposes. Possible values are video, image, pdf, document and archive. */
    public function kind(): string
    {
        $mime = strtolower($this->mime_type ?? '');
        $extension = strtolower(pathinfo($this->title, PATHINFO_EXTENSION));

        return match (true) {
            str_starts_with($mime, 'video/') || in_array($extension, ['mp4', 'webm', 'mov'], true) => 'video',
            str_starts_with($mime, 'image/') || in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) => 'image',
            $mime === 'application/pdf' || $extension === 'pdf' => 'pdf',
            $extension === 'zip' => 'archive',
            default => 'document',
        };
    }

    /**
     * Returns the file data used by the course page.
     *
     * @return array{id: int, title: string, mime_type: string|null, size_label: string, kind: string}
     */
    public function reference(): array
    {
        return [
            'id' => (int) $this->getKey(),
            'title' => $this->title,
            'mime_type' => $this->mime_type,
            'size_label' => $this->sizeLabel(),
            'kind' => $this->kind(),
        ];
    }
}
