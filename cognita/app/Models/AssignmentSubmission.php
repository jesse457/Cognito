<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssignmentSubmissionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Stores one student's submission for an assignment. */
class AssignmentSubmission extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'assignment_id',
        'student_id',
        'body',
        'file_path',
        'file_name',
        'mime_type',
        'size',
        'status',
        'grade',
        'feedback',
        'submitted_at',
        'graded_at',
        'graded_by',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AssignmentSubmissionStatus::class,
            'size' => 'integer',
            'grade' => 'integer',
            'submitted_at' => 'datetime',
            'graded_at' => 'datetime',
        ];
    }

    /** Returns the assignment relation for this assignment submission. @return BelongsTo<Assignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /** Returns the student relation for this assignment submission. @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** Returns the attached documents relation for this submission. @return HasMany<AssignmentSubmissionDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(AssignmentSubmissionDocument::class, 'assignment_submission_id')
            ->orderBy('position')
            ->orderBy('id');
    }

    /** Returns the grader relation for this assignment submission. @return BelongsTo<User, $this> */
    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    /** Returns whether this submission has been graded. */
    public function isGraded(): bool
    {
        return $this->status->isGraded();
    }
}
