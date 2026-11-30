<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssessmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The final test an AI writes for one student when they finish a course.
 *
 * Questions are stored as data rather than generated on every page load: the
 * same paper is shown until it is submitted, and a retake explicitly replaces
 * it with a fresh set.
 */
class CourseAssessment extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'course_id',
        'status',
        'questions',
        'total_questions',
        'score',
        'percent',
        'summary',
        'weaknesses',
        'strengths',
        'generated_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => AssessmentStatus::class,
            'questions' => 'array',
            'weaknesses' => 'array',
            'strengths' => 'array',
            'total_questions' => 'integer',
            'score' => 'integer',
            'percent' => 'integer',
            'generated_at' => 'datetime',
            'completed_at' => 'datetime',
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

    /** @return HasMany<CourseAssessmentAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(CourseAssessmentAnswer::class);
    }

    public function isReady(): bool
    {
        return $this->status === AssessmentStatus::Ready;
    }

    public function isCompleted(): bool
    {
        return $this->status === AssessmentStatus::Completed;
    }

    public function passed(): bool
    {
        return $this->isCompleted()
            && (int) $this->percent >= (int) config('study.assessment.pass_percent', 70);
    }

    public function answerFor(int $index): ?CourseAssessmentAnswer
    {
        return $this->answers->firstWhere('question_index', $index);
    }
}
