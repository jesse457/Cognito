<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Work an instructor sets for one class, or for a whole course. */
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

    /** A course assignment is not tied to one class. */
    public function isCourseScoped(): bool
    {
        return $this->classroom_id === null && $this->course_id !== null;
    }

    /** The line the UI shows under the title: the class, the course, or both. */
    public function audienceLabel(): string
    {
        return $this->classroom?->name
            ?? $this->course?->title
            ?? 'All students';
    }

    /**
     * The assignments a student may see: work for a class they belong to, plus
     * course assignments for a course they are enrolled in.
     *
     * @param  Builder<Assignment>  $query
     * @return Builder<Assignment>
     */
    public function scopeVisibleToStudent(Builder $query, User $student): Builder
    {
        return $query->where(function (Builder $query) use ($student): void {
            $query->whereHas('classroom.memberships', fn (Builder $members): Builder => $members
                ->where('student_id', $student->getKey()))
                ->orWhere(function (Builder $query) use ($student): void {
                    $query->whereNull('classroom_id')
                        ->whereHas('course.enrollments', fn (Builder $enrollments): Builder => $enrollments
                            ->where('student_id', $student->getKey())
                            ->whereIn('status', EnrollmentStatus::values()));
                });
        });
    }
}
