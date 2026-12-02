<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The assessment attached to one lesson.
 *
 * Every published lesson has exactly one of these. It is written by the
 * instructor when they supply questions, or by the AI from the lesson body.
 */
class LessonAssessment extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'lesson_id',
        'course_id',
        'created_by',
        'title',
        'type',
        'source',
        'pass_percent',
    ];

    protected function casts(): array
    {
        return [
            'pass_percent' => 'integer',
        ];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<AssessmentQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(AssessmentQuestion::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<AssessmentAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    public function latestAttemptFor(User $student): ?AssessmentAttempt
    {
        return $this->attempts()
            ->where('user_id', $student->getKey())
            ->latest('completed_at')
            ->latest('id')
            ->first();
    }

    public function passedBy(User $student): bool
    {
        return $this->attempts()
            ->where('user_id', $student->getKey())
            ->where('passed', true)
            ->exists();
    }
}
