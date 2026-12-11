<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stores one student's attempt at a lesson assessment. */
class AssessmentAttempt extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'lesson_assessment_id',
        'user_id',
        'score',
        'total',
        'percent',
        'passed',
        'answers',
        'feedback',
        'completed_at',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'total' => 'integer',
            'percent' => 'integer',
            'passed' => 'boolean',
            'answers' => 'array',
            'feedback' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    /** Returns the assessment relation for this assessment attempt. @return BelongsTo<LessonAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(LessonAssessment::class, 'lesson_assessment_id');
    }

    /** Returns the user relation for this assessment attempt. @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
