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
 * Stores one classroom that students join with a join code.
 *
 * Each classroom has one shared board and can have live call sessions. The join code is generated when the classroom is created and changes only when the instructor rotates it.
 */
class Classroom extends Model
{
    /** @use HasFactory<ClassroomFactory> */
    use HasFactory;

    /** Characters used to generate a join code. Characters that are easy to confuse when read aloud are excluded. */
    private const KEY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const KEY_LENGTH = 6;

    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'instructor_id',
        'name',
        'join_code',
        'requires_school_id',
        'school_id_label',
    ];

    /** Registers model event handlers. A join code is generated when a classroom is created, and a board is created after the classroom is created. */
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

    /** Returns a new join code that is not already used by another classroom. The lookup reads from the database. */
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

    /** Returns the normalized form of a join code entered by a student. The code is converted to upper case and non-alphanumeric characters are removed before lookup. */
    public static function normalizeJoinCode(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper($code)) ?? '';
    }

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_school_id' => 'boolean',
        ];
    }

    /** Returns whether students must enter a school identifier before entering a live session. */
    public function requiresSchoolId(): bool
    {
        return (bool) $this->requires_school_id;
    }

    /** Returns the label shown for the school identifier field, or a sensible default. */
    public function schoolIdLabel(): string
    {
        $label = trim((string) $this->school_id_label);

        return $label !== '' ? $label : 'School ID';
    }

    /**
     * Returns the student's display name in this class. When the instructor
     * collects school IDs and this student has one recorded, the school ID
     * is shown in the username, e.g. "Jane Doe (SCH-123)". The stored user
     * name is never changed.
     *
     * @param  ?string  $schoolId  School ID already loaded for the student, or null to read it from the membership.
     */
    public function displayNameFor(User $student, ?string $schoolId = null): string
    {
        if (! $this->requiresSchoolId()) {
            return (string) $student->name;
        }

        $schoolId ??= $this->membershipFor($student)?->school_id;
        $schoolId = is_string($schoolId) ? trim($schoolId) : '';

        return $schoolId !== '' ? sprintf('%s (%s)', $student->name, $schoolId) : (string) $student->name;
    }

    /** Returns the course relation for this classroom. @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Returns the instructor relation for this classroom. @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** Returns the memberships relation for this classroom. @return HasMany<ClassroomMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(ClassroomMembership::class);
    }

    /** Returns the students relation for this classroom. @return BelongsToMany<User, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_memberships', 'classroom_id', 'student_id')
            ->withPivot('joined_at')
            ->withTimestamps();
    }

    /** Returns the assignments set for this classroom. @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** Returns the board relation for this classroom. @return HasOne<ClassBoard, $this> */
    public function board(): HasOne
    {
        return $this->hasOne(ClassBoard::class);
    }

    /**
     * Returns the board for this classroom. If the classroom has no board, a board is created and saved to the database, and that board is returned.
     */
    public function boardOrCreate(): ClassBoard
    {
        return $this->board()->firstOrCreate([], [
            'surface' => BoardSurface::Canvas,
            'title' => BoardSurface::Canvas->label(),
        ]);
    }

    /** Returns the call sessions for this classroom. @return HasMany<CallSession, $this> */
    public function callSessions(): HasMany
    {
        return $this->hasMany(CallSession::class);
    }

    /** Returns the documents uploaded to this classroom. @return HasMany<ClassDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ClassDocument::class);
    }

    /** Returns the attendance records for this classroom. @return HasMany<AttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** Returns the polls created for this classroom. @return HasMany<Poll, $this> */
    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    /** Limits the query to classrooms owned by the given instructor.
     *
     * @param  Builder<Classroom>  $query
     */
    public function scopeOwnedBy(Builder $query, User $instructor): void
    {
        $query->where('instructor_id', $instructor->getKey());
    }

    /** Returns whether the given student is a member of this classroom. */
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

    /** Returns the membership record for the given student, or null if the student has not joined this classroom. */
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

    /** Returns whether this classroom belongs to a paid course. */
    public function requiresPayment(): bool
    {
        return $this->course?->requiresPayment() ?? false;
    }

    /** Returns whether the given student can enter the live room for this classroom at this time. The student must be a member and must have paid access where payment is required. */
    public function hasPaidAccess(User $student): bool
    {
        if (! $this->hasMember($student)) {
            return false;
        }

        return $this->course?->enrollmentFor($student)?->grantsAccess() ?? true;
    }

    /** Returns the LiveKit room name for this classroom. The name is stable for the lifetime of the classroom. */
    public function roomName(): string
    {
        return sprintf('%s-%d', (string) config('services.livekit.room_prefix', 'cognita-class'), $this->getKey());
    }
}
