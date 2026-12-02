<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One student's submission of a lesson assessment. */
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

    /** @return BelongsTo<LessonAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(LessonAssessment::class, 'lesson_assessment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
