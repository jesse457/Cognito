<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Notifications\QueuedResetPassword;
use Bavix\Wallet\Interfaces\Wallet;
use Bavix\Wallet\Traits\HasWallet;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Stores one user account.
 *
 * The role column mirrors the single Spatie role assigned to the user. Authorization decisions use Spatie permissions.
 */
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
        'google_id',
        'password',
        'bio',
        'role',
        'status',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    /**
     * Sends the password reset email through the queue.
     *
     * The framework broker creates the token as usual. Only delivery differs:
     * the queued notification keeps SMTP off the request path, so requesting
     * a reset or an invitation returns immediately.
     *
     * @param  string  $token  The password reset token from the broker.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    /**
     * Keeps the Spatie role assignment and the indexed role column in sync.
     *
     * The role column mirrors the single Spatie role assigned to the user. Role-filtered admin queries use the indexed column, while authorization decisions use Spatie. Writes through either path update the other value. The mirrored values are written with a direct database update that does not fire model events, preventing recursive updates.
     */
    /** Indicates that the mirrored role column changed during saving and must be synced after the model is saved. */
    private bool $roleSyncPending = false;

    protected static function booted(): void
    {
        // The pending sync must be recorded during saving because wasChanged() is empty by the time the saved event fires.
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

    /**
     * Syncs the Spatie roles for this user and updates the mirrored role column.
     *
     * @param  mixed  ...$roles
     */
    public function syncRoles(...$roles): static
    {
        $this->spatieSyncRoles(...$roles);
        $this->mirrorRoleColumn();

        return $this;
    }

    /**
     * Assigns Spatie roles to this user and updates the mirrored role column.
     *
     * @param  mixed  ...$roles
     */
    public function assignRole(...$roles): static
    {
        $this->spatieAssignRole(...$roles);
        $this->mirrorRoleColumn();

        return $this;
    }

    /**
     * Removes Spatie roles from this user and updates the mirrored role column.
     *
     * @param  mixed  ...$role
     */
    public function removeRole(...$role): static
    {
        $this->spatieRemoveRole(...$role);
        $this->mirrorRoleColumn();

        return $this;
    }

    /** Writes the first assigned Spatie role to the indexed role column. This method updates the database directly. */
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

    /** Returns the courses instructed by this user. @return HasMany<Course, $this> */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    /** Returns the classrooms instructed by this user. @return HasMany<Classroom, $this> */
    public function classrooms(): HasMany
    {
        return $this->hasMany(Classroom::class, 'instructor_id');
    }

    /** Returns the enrollments for this user as a student. @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    /** Returns the classroom memberships for this user as a student. @return HasMany<ClassroomMembership, $this> */
    public function classroomMemberships(): HasMany
    {
        return $this->hasMany(ClassroomMembership::class, 'student_id');
    }

    /** Returns the attendance records for this user. @return HasMany<AttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** Returns the payment transactions for this user as an instructor. @return HasMany<PaymentTransaction, $this> */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'instructor_id');
    }

    /** Returns the classrooms that this user has joined as a student. @return BelongsToMany<Classroom, $this> */
    public function joinedClassrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'classroom_memberships', 'student_id', 'classroom_id')
            ->withPivot('joined_at')
            ->withTimestamps();
    }

    /** Returns the courses instructed by this user. @return HasMany<Course, $this> */
    public function authoredCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    /** Returns the concepts recorded as weaknesses for this user. @return HasMany<StudentWeakness, $this> */
    public function weaknesses(): HasMany
    {
        return $this->hasMany(StudentWeakness::class);
    }

    /** Returns the assessment attempts made by this user. @return HasMany<AssessmentAttempt, $this> */
    public function assessmentAttempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    /** Returns the assignment submissions made by this user as a student. @return HasMany<AssignmentSubmission, $this> */
    public function assignmentSubmissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class, 'student_id');
    }

    // Role and permission helpers.

    /**
     * Returns whether this user has the given permission through Spatie. The check uses the Gate and the Spatie permission cache.
     */
    public function hasPermission(Permission $permission): bool
    {
        return $this->can($permission->value);
    }

    /** Returns whether this account has the Active status. */
    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Returns whether this user has the Admin role. If the Spatie roles relation is already loaded, the check uses Spatie. Otherwise, the check uses the mirrored role column. This avoids an extra query for a newly authenticated user.
     */
    public function isAdmin(): bool
    {
        return $this->relationLoaded('roles')
            ? $this->hasRole(UserRole::Admin->value)
            : $this->role === UserRole::Admin;
    }

    /** Returns whether this user has the Instructor role. Uses the loaded Spatie roles relation if available, and otherwise uses the mirrored role column. */
    public function isInstructor(): bool
    {
        return $this->relationLoaded('roles')
            ? $this->hasRole(UserRole::Instructor->value)
            : $this->role === UserRole::Instructor;
    }

    /** Returns whether this user has the Student role. Uses the loaded Spatie roles relation if available, and otherwise uses the mirrored role column. */
    public function isStudent(): bool
    {
        return $this->relationLoaded('roles')
            ? $this->hasRole(UserRole::Student->value)
            : $this->role === UserRole::Student;
    }

    /**
     * Returns whether this user has uploaded a profile photo.
     */
    public function hasAvatar(): bool
    {
        return $this->avatar_path !== null && $this->avatar_path !== '';
    }

    /**
     * Returns the URL for this user's profile photo, or null when none is set.
     *
     * The URL includes a short version taken from the stored path. Replacing
     * the photo changes the path, so the new image is fetched immediately
     * instead of coming from the browser cache.
     */
    public function avatarUrl(): ?string
    {
        if (! $this->hasAvatar()) {
            return null;
        }

        return route('avatars.show', [
            'user' => $this->getKey(),
            'v' => substr((string) md5((string) $this->avatar_path), 0, 10),
        ]);
    }

    /** Returns a two-letter monogram for use in avatars and call tiles. Returns a question mark if the name is empty. */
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
