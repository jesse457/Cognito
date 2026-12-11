<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LessonProgressStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stores one student's progress in one lesson. */
class LessonProgress extends Model
{
    protected $table = 'lesson_progress';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'lesson_id',
        'status',
        'watched_seconds',
        'last_viewed_at',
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
            'status' => LessonProgressStatus::class,
            'watched_seconds' => 'integer',
            'last_viewed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** Returns the user relation for this lesson progress. @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Returns the lesson relation for this lesson progress. @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** Returns whether this progress record has the Completed status. */
    public function isCompleted(): bool
    {
        return $this->status === LessonProgressStatus::Completed;
    }
}
