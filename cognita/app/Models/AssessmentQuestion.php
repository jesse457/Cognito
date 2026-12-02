<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One multiple-choice question inside a lesson assessment. */
class AssessmentQuestion extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'lesson_assessment_id',
        'position',
        'prompt',
        'options',
        'correct_index',
        'concept',
        'explanation',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'options' => 'array',
            'correct_index' => 'integer',
        ];
    }

    /** @return BelongsTo<LessonAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(LessonAssessment::class, 'lesson_assessment_id');
    }

    public function correctOption(): ?string
    {
        return $this->options[$this->correct_index] ?? null;
    }
}
