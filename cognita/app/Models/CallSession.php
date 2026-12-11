<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LiveSessionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stores one session of one classroom call and the period during which the call was open.
 *
 * This model stores the session timing and token only. Board drawings are stored elsewhere. The session status moves from scheduled to live to completed. A scheduled session can be entered by students before it starts, and students wait until the instructor starts it. The instructor ends a live session explicitly. A lost network connection or a rejoin does not end a live session.
 */
class CallSession extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'course_id',
        'lesson_id',
        'title',
        'description',
        'starts_at',
        'ends_at',
        'status',
        'token',
        'opened_by',
        'last_seen_at',
        'ended_at',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LiveSessionStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** Returns the classroom relation for this call session. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the course relation for this call session. @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Returns the lesson relation for this call session. @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** Returns the opener relation for this call session. @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** Returns the polls relation for this call session. @return HasMany<Poll, $this> */
    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    /** Returns the materials relation for this call session. @return BelongsToMany<ClassDocument, $this> */
    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(ClassDocument::class, 'session_materials')
            ->withTimestamps()
            ->orderBy('class_documents.id');
    }

    /** Returns whether this session is live and has not ended. */
    public function isLive(): bool
    {
        return $this->status === LiveSessionStatus::Live && $this->ended_at === null;
    }

    /** Returns whether this session is scheduled. */
    public function isScheduled(): bool
    {
        return $this->status === LiveSessionStatus::Scheduled;
    }

    /** Returns whether this session has the Completed status. */
    public function isEnded(): bool
    {
        return $this->status === LiveSessionStatus::Completed;
    }

    /**
     * Returns whether this session is over. A session is over if it has the Completed status, or if it was scheduled and its planned end time has passed without the session being started.
     */
    public function hasPassed(): bool
    {
        if ($this->isEnded()) {
            return true;
        }

        if (! $this->isScheduled()) {
            return false;
        }

        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    /**
     * Returns the state of this session as shown to a student. Returns "live" if the room is open and the student can join. Returns "waiting" if the session was announced and has not started yet. Returns "passed" if the session is over and cannot be rejoined.
     */
    public function state(): string
    {
        if ($this->isLive()) {
            return 'live';
        }

        if ($this->isScheduled()) {
            return $this->hasPassed() ? 'passed' : 'waiting';
        }

        return 'passed';
    }
}
