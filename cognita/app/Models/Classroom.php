<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BoardSurface;
use Database\Factories\ClassroomFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A class is the unit students join with a key, and the unit that owns a live
 * group call plus one shared board. The key is generated once and never
 * changes unless the instructor rotates it.
 */
class Classroom extends Model
{
    /** @use HasFactory<ClassroomFactory> */
    use HasFactory;

    /** Characters that are hard to confuse when a key is read aloud. */
    private const KEY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const KEY_LENGTH = 6;

    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'instructor_id',
        'name',
        'join_code',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $classroom): void {
            $classroom->join_code ??= self::generateJoinCode();
        });

        static::created(function (self $classroom): void {
            $classroom->board()->create([
                'surface' => 'canvas',
                'title' => 'Canvas',
            ]);
        });
    }

    public static function generateJoinCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < self::KEY_LENGTH; $i++) {
                $code .= self::KEY_ALPHABET[random_int(0, strlen(self::KEY_ALPHABET) - 1)];
            }
        } while (self::query()->where('join_code', $code)->exists());

        return $code;
    }

    /** Normalise whatever the student typed before the key is looked up. */
    public static function normalizeJoinCode(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper($code)) ?? '';
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** @return HasMany<ClassroomMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(ClassroomMembership::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_memberships', 'classroom_id', 'student_id')
            ->withPivot('joined_at')
            ->withTimestamps();
    }

    /** Work set for this class. @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** @return HasOne<ClassBoard, $this> */
    public function board(): HasOne
    {
        return $this->hasOne(ClassBoard::class);
    }

    /**
     * The board of this class.
     *
     * Every class is created with its board, so this is a plain lookup; the
     * create is the safety net for a class that somehow lost one.
     */
    public function boardOrCreate(): ClassBoard
    {
        return $this->board()->firstOrCreate([], [
            'surface' => BoardSurface::Canvas,
            'title' => BoardSurface::Canvas->label(),
        ]);
    }

    /** The rooms of this class; only one is normally live. @return HasMany<CallSession, $this> */
    public function callSessions(): HasMany
    {
        return $this->hasMany(CallSession::class);
    }

    /** PDFs that have ever been attached to this class. @return HasMany<ClassDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ClassDocument::class);
    }

    /** Automatic call attendance rows. @return HasMany<AttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** Live polls opened in this class. @return HasMany<Poll, $this> */
    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    /** @param  Builder<Classroom>  $query */
    public function scopeOwnedBy(Builder $query, User $instructor): void
    {
        $query->where('instructor_id', $instructor->getKey());
    }

    public function hasMember(User $student): bool
    {
        if (
            $this->relationLoaded('memberships')
            && $this->memberships->contains(
                static fn (ClassroomMembership $membership): bool => (int) $membership->student_id === (int) $student->getKey(),
            )
        ) {
            return true;
        }

        return $this->memberships()->where('student_id', $student->getKey())->exists();
    }

    /** The student's membership row, if they have joined this class. */
    public function membershipFor(User $student): ?ClassroomMembership
    {
        if ($this->relationLoaded('memberships')) {
            $membership = $this->memberships->firstWhere('student_id', (int) $student->getKey());

            if ($membership !== null) {
                return $membership;
            }
        }

        return $this->memberships()->where('student_id', $student->getKey())->first();
    }

    /** Whether this class belongs to a course that charges for access. */
    public function requiresPayment(): bool
    {
        return $this->course?->requiresPayment() ?? false;
    }

    /** Whether this student can enter the live room right now. */
    public function hasPaidAccess(User $student): bool
    {
        if (! $this->hasMember($student)) {
            return false;
        }

        return $this->course?->enrollmentFor($student)?->grantsAccess() ?? true;
    }

    /** The LiveKit room name. Stable for the lifetime of the class. */
    public function roomName(): string
    {
        return sprintf('%s-%d', (string) config('services.livekit.room_prefix', 'cognita-class'), $this->getKey());
    }
}
