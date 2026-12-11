<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssessmentQuestionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stores one question in a lesson assessment. */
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

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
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

    /** Returns the assessment relation for this assessment question. @return BelongsTo<LessonAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(LessonAssessment::class, 'lesson_assessment_id');
    }

    /** Returns whether this question is an essay question. */
    public function isEssay(): bool
    {
        return $this->type === AssessmentQuestionType::Essay;
    }

    /** Returns the correct option for this question, or null if there is no correct option. */
    public function correctOption(): ?string
    {
        return $this->options[$this->correct_index] ?? null;
    }
}
