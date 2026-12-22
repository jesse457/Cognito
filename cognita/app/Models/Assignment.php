<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Stores an assignment set by an instructor for a classroom or a course. */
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

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'max_points' => 'integer',
            'size' => 'integer',
        ];
    }

    /** Returns whether this assignment has an attached handout file. */
    public function hasHandout(): bool
    {
        return $this->file_path !== null;
    }

    /** Returns the classroom relation for this assignment. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the course relation for this assignment. @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Returns the lesson relation for this assignment. @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** Returns the creator relation for this assignment. @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Returns the submissions relation for this assignment. @return HasMany<AssignmentSubmission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    /** Returns the attached brief documents relation for this assignment. @return HasMany<AssignmentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(AssignmentDocument::class)->orderBy('position')->orderBy('id');
    }

    /** Returns the submission for relation for this assignment. @return HasOne<AssignmentSubmission, $this> */
    public function submissionFor(): HasOne
    {
        return $this->hasOne(AssignmentSubmission::class);
    }

    /** Returns whether the due date for this assignment has passed. */
    public function isOverdue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast();
    }

    /** Returns whether this assignment is set for a course and not for a specific classroom. */
    public function isCourseScoped(): bool
    {
        return $this->classroom_id === null && $this->course_id !== null;
    }

    /** Returns the label shown under the assignment title in the user interface. The label is the classroom name, the course title, or both. If neither is set, the method states that the assignment is for all students. */
    public function audienceLabel(): string
    {
        return $this->classroom?->name
            ?? $this->course?->title
            ?? 'This assignment is for all students.';
    }

    /**
     * Limits the query to assignments that a student may see. This includes assignments for a classroom that the student belongs to and course assignments for a course in which the student is enrolled.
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
