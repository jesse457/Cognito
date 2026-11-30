<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One submitted answer on a course assessment. */
class CourseAssessmentAnswer extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'course_assessment_id',
        'question_index',
        'question_id',
        'answer_index',
        'is_correct',
        'concept',
        'lesson_id',
        'feedback',
    ];

    protected function casts(): array
    {
        return [
            'question_index' => 'integer',
            'answer_index' => 'integer',
            'is_correct' => 'boolean',
        ];
    }

    /** @return BelongsTo<CourseAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(CourseAssessment::class, 'course_assessment_id');
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
