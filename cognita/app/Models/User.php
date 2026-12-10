<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Bavix\Wallet\Interfaces\Wallet;
use Bavix\Wallet\Traits\HasWallet;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements Wallet
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles {
        syncRoles as spatieSyncRoles;
        assignRole as spatieAssignRole;
        removeRole as spatieRemoveRole;
    }
    use HasWallet, Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    /**
     * Keep the Spatie assignment and the indexed `role` column in step.
     *
     * The column is a denormalised mirror of the single Spatie role: it
     * keeps role-filtered admin queries on one indexed column, while every
     * authorization decision (middleware, Gate/can()) reads Spatie. Writes
     * through either path re-sync the other; the mirror write is a direct
     * UPDATE that fires no events, so the two hooks cannot recurse.
     */
    /** Set in `saving` when the mirrored column changes; consumed in `saved`. */
    private bool $roleSyncPending = false;

    protected static function booted(): void
    {
        // `wasChanged()` is already empty by the time `saved` fires, so the
        // pending sync is captured while the change is still dirty.
        static::saving(static function (User $user): void {
            if ($user->isDirty('role')) {
                $user->roleSyncPending = true;
            }
        });

        static::saved(static function (User $user): void {
            if ($user->roleSyncPending) {
                $user->roleSyncPending = false;
                $user->syncRoles($user->role->provision());
            }
        });
    }

    /** @param mixed ...$roles */
    public function syncRoles(...$roles): static
    {
        $this->spatieSyncRoles(...$roles);
        $this->mirrorRoleColumn();

        return $this;
    }

    /** @param mixed ...$roles */
    public function assignRole(...$roles): static
    {
        $this->spatieAssignRole(...$roles);
        $this->mirrorRoleColumn();

        return $this;
    }

    public function removeRole(...$role): static
    {
        $this->spatieRemoveRole(...$role);
        $this->mirrorRoleColumn();

        return $this;
    }

    /** Write the first assigned Spatie role back to the indexed column. */
    private function mirrorRoleColumn(): void
    {
        $name = $this->roles->first()?->name;
        $role = $name === null ? null : UserRole::tryFrom($name);

        if ($role === null || $role === $this->role) {
            return;
        }

        $this->setAttribute('role', $role);

        static::query()->whereKey($this->getKey())->update(['role' => $role->value]);
    }

    // ---------------------------------------------------------------------
    // Relationships
    // ---------------------------------------------------------------------

    /** Courses this user instructs. @return HasMany<Course, $this> */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    /** Classes this user instructs. @return HasMany<Classroom, $this> */
    public function classrooms(): HasMany
    {
        return $this->hasMany(Classroom::class, 'instructor_id');
    }

    /** Courses this student is enrolled in. @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    /** Classes this student joined with a key. @return HasMany<ClassroomMembership, $this> */
    public function classroomMemberships(): HasMany
    {
        return $this->hasMany(ClassroomMembership::class, 'student_id');
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** Collections this instructor earned. @return HasMany<PaymentTransaction, $this> */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'instructor_id');
    }

    /** Classes this student joined with a key. @return BelongsToMany<Classroom, $this> */
    public function joinedClassrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'classroom_memberships', 'student_id', 'classroom_id')
            ->withPivot('joined_at')
            ->withTimestamps();
    }

    /** Courses this teacher authored. @return HasMany<Course, $this> */
    public function authoredCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    /** Concepts this student still finds difficult. @return HasMany<StudentWeakness, $this> */
    public function weaknesses(): HasMany
    {
        return $this->hasMany(StudentWeakness::class);
    }

    /** Lesson assessments this student has attempted. @return HasMany<AssessmentAttempt, $this> */
    public function assessmentAttempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    /** Assignments this student has submitted. @return HasMany<AssignmentSubmission, $this> */
    public function assignmentSubmissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class, 'student_id');
    }

    // ---------------------------------------------------------------------
    // Role helpers
    // ---------------------------------------------------------------------

    /**
     * Spatie-backed permission check (Gate + permission cache), keeping the
     * typed enum call sites in policies.
     */
    public function hasPermission(Permission $permission): bool
    {
        return $this->can($permission->value);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Role checks read Spatie when the relation is already loaded, and the
     * mirrored column otherwise — so policy checks on a freshly
     * authenticated user cost no extra query.
     */
    public function isAdmin(): bool
    {
        return $this->relationLoaded('roles')
            ? $this->hasRole(UserRole::Admin->value)
            : $this->role === UserRole::Admin;
    }

    public function isInstructor(): bool
    {
        return $this->relationLoaded('roles')
            ? $this->hasRole(UserRole::Instructor->value)
            : $this->role === UserRole::Instructor;
    }

    public function isStudent(): bool
    {
        return $this->relationLoaded('roles')
            ? $this->hasRole(UserRole::Student->value)
            : $this->role === UserRole::Student;
    }

    /** Two-letter monogram for avatars and call tiles. */
    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : '?';
    }
}
