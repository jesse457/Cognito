<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Work an instructor sets for one class. */
class Assignment extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'course_id',
        'lesson_id',
        'created_by',
        'title',
        'description',
        'instructions',
        'file_path',
        'file_name',
        'mime_type',
        'size',
        'due_at',
        'max_points',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'max_points' => 'integer',
            'size' => 'integer',
        ];
    }

    public function hasHandout(): bool
    {
        return $this->file_path !== null;
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<AssignmentSubmission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    /** @return HasOne<AssignmentSubmission, $this> */
    public function submissionFor(): HasOne
    {
        return $this->hasOne(AssignmentSubmission::class);
    }

    public function isOverdue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast();
    }
}
