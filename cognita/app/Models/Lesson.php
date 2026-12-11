<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LessonStatus;
use App\Enums\LessonType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/** Stores one self-paced lesson in a course section. */
class Lesson extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'section_id',
        'title',
        'type',
        'status',
        'content',
        'video_url',
        'duration_minutes',
        'position',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LessonType::class,
            'status' => LessonStatus::class,
            'duration_minutes' => 'integer',
            'position' => 'integer',
        ];
    }

    /** Returns the section relation for this lesson. @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** Returns the course relation for this lesson. @return HasOneThrough<Course, Section, $this> */
    public function course(): HasOneThrough
    {
        return $this->hasOneThrough(
            Course::class,
            Section::class,
            'id',
            'id',
            'section_id',
            'course_id',
        );
    }

    /** Returns the progress relation for this lesson. @return HasMany<LessonProgress, $this> */
    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /** Returns the materials relation for this lesson. @return HasMany<CourseMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(CourseMaterial::class);
    }

    /** Returns the assessment that students must pass to complete this lesson. @return HasOne<LessonAssessment, $this> */
    public function assessment(): HasOne
    {
        return $this->hasOne(LessonAssessment::class);
    }

    /** Returns the assignments that are linked to this lesson. @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** Limits the query to published lessons.
     *
     * @param  Builder<Lesson>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', LessonStatus::Published);
    }

    /** Returns whether this lesson has the Published status. */
    public function isPublished(): bool
    {
        return $this->status === LessonStatus::Published;
    }
}
