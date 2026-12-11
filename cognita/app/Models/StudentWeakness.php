<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores one concept that a student finds difficult, with a running mastery score.
 *
 * Each assessment answer updates this record. The tutor uses these records to focus on concepts that the student answers incorrectly.
 */
class StudentWeakness extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'course_id',
        'lesson_id',
        'concept',
        'mastery',
        'attempts',
        'correct',
        'last_assessed_at',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mastery' => 'integer',
            'attempts' => 'integer',
            'correct' => 'integer',
            'last_assessed_at' => 'datetime',
        ];
    }

    /** Returns the user relation for this student weakness. @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Returns the course relation for this student weakness. @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Returns the lesson relation for this student weakness. @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** Returns whether the student mastery score for this concept is below 70. */
    public function isWeak(): bool
    {
        return $this->mastery < 70;
    }

    /** Limits the query to concepts with a mastery score below 70.
     *
     * @param  Builder<StudentWeakness>  $query
     */
    public function scopeWeak(Builder $query): void
    {
        $query->where('mastery', '<', 70);
    }
}
