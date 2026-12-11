<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CourseStatus;
use App\Enums\Currency;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Number;

/**
 * Stores one course owned by an instructor.
 *
 * A course contains sections and lessons. Classrooms may be attached to a course for live classes. A course is free unless the instructor marks it as paid. Students enroll in the course, and paid courses remain locked until payment is confirmed.
 */
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'title',
        'description',
        'status',
        'is_private',
        'instructor_id',
        'is_paid',
        'price_cents',
        'currency',
        'payment_url',
        'payment_instructions',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CourseStatus::class,
            'currency' => Currency::class,
            'is_private' => 'boolean',
            'is_paid' => 'boolean',
            'price_cents' => 'integer',
        ];
    }

    /** Returns the instructor relation for this course. @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** Returns the classrooms relation for this course. @return HasMany<Classroom, $this> */
    public function classrooms(): HasMany
    {
        return $this->hasMany(Classroom::class);
    }

    /** Returns the sections of this course in order. @return HasMany<Section, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('position')->orderBy('id');
    }

    /** Returns every lesson in this course in curriculum order. @return HasManyThrough<Lesson, Section, $this> */
    public function lessons(): HasManyThrough
    {
        return $this->hasManyThrough(Lesson::class, Section::class)->orderBy('lessons.position');
    }

    /** Returns the files attached to this course or its lessons. @return HasMany<CourseMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(CourseMaterial::class);
    }

    /** Returns the enrollments for this course. @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Returns the lesson assessments for this course. @return HasMany<LessonAssessment, $this> */
    public function lessonAssessments(): HasMany
    {
        return $this->hasMany(LessonAssessment::class);
    }

    /** Returns the assignments for this course. @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** Returns the enrollment record for the given student, or null if the student is not enrolled in this course. */
    public function enrollmentFor(User $student): ?Enrollment
    {
        if ($this->relationLoaded('enrollments')) {
            $enrollment = $this->enrollments->firstWhere('student_id', (int) $student->getKey());

            if ($enrollment !== null) {
                return $enrollment;
            }
        }

        return $this->enrollments()->where('student_id', $student->getKey())->first();
    }

    /** Returns whether the given student is enrolled in this course with access. */
    public function isEnrolledBy(User $student): bool
    {
        return $this->enrollmentFor($student)?->grantsAccess() ?? false;
    }

    /** Returns whether this course has the Published status. */
    public function isPublished(): bool
    {
        return $this->status === CourseStatus::Published;
    }

    /** Returns whether payment is required to access lessons in this course. */
    public function requiresPayment(): bool
    {
        return $this->is_paid;
    }

    /** Returns the course price formatted for display in the course currency. */
    public function priceLabel(): string
    {
        return Number::currency($this->price_cents / 100, $this->currency?->value ?? Currency::USD->value);
    }

    /** Returns the price that a student must pay for this course, in the course currency. */
    public function price(): float
    {
        return $this->price_cents / 100;
    }
}
