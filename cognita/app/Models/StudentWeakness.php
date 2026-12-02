<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One concept a student finds difficult, with a running mastery score.
 *
 * Every assessment answer updates the row, so the tutor can focus on the
 * concepts this student actually gets wrong.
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

    protected function casts(): array
    {
        return [
            'mastery' => 'integer',
            'attempts' => 'integer',
            'correct' => 'integer',
            'last_assessed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    public function isWeak(): bool
    {
        return $this->mastery < 70;
    }

    /** @param  Builder<StudentWeakness>  $query */
    public function scopeWeak(Builder $query): void
    {
        $query->where('mastery', '<', 70);
    }
}
