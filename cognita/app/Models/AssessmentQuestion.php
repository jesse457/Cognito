<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssessmentQuestionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One question inside a lesson assessment. */
class AssessmentQuestion extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'lesson_assessment_id',
        'position',
        'type',
        'prompt',
        'options',
        'correct_index',
        'concept',
        'explanation',
        'model_answer',
        'key_points',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'type' => AssessmentQuestionType::class,
            'options' => 'array',
            'correct_index' => 'integer',
            'key_points' => 'array',
        ];
    }

    /** @return BelongsTo<LessonAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(LessonAssessment::class, 'lesson_assessment_id');
    }

    public function isEssay(): bool
    {
        return $this->type === AssessmentQuestionType::Essay;
    }

    public function correctOption(): ?string
    {
        return $this->options[$this->correct_index] ?? null;
    }
}
