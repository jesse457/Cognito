<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The single authorization and scoping boundary for classes.
 *
 * Every controller, service and call-token request resolves a class through
 * this class, so "may this user touch that class?" is answered in exactly one
 * place. Missing rows are 404 and forbidden ones 403, so a probe can never
 * distinguish "does not exist" from "not yours".
 */
class ClassroomAccess
{
    public function __construct(
        private CourseEnrollmentService $enrollments,
    ) {}

    public const ROLE_HOST = 'host';

    public const ROLE_PARTICIPANT = 'participant';

    /** Classes the instructor owns, newest first, with roster counts. */
    public function forInstructor(User $instructor): Collection
    {
        return Classroom::query()
            ->with('course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions')
            ->withCount('memberships')
            ->ownedBy($instructor)
            ->orderByDesc('id')
            ->get();
    }

    /** Classes a student has joined with a key, newest first. */
    public function forStudent(User $student, string $key = ''): Collection
    {
        $key = trim($key);

        return Classroom::query()
            ->with([
                'course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions',
                'instructor:id,name',
                // The caller's own membership and course payment state, so
                // neither becomes one query per card.
                'memberships' => fn ($query) => $query->where('student_id', $student->getKey()),
                'course.enrollments' => fn ($query) => $query->where('student_id', $student->getKey()),
            ])
            ->withCount('memberships')
            ->where(function ($query) use ($student, $key): void {
                $query->whereHas('memberships', fn ($query) => $query->where('student_id', $student->getKey()));

                if ($key !== '') {
                    $query->orWhere('join_code', $key);
                }
            })
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Accept a class key for a student.
     *
     * Joining is idempotent: entering the key again returns the same class
     * instead of creating a duplicate membership.
     *
     * @throws ValidationException when the key does not match a class
     */
    public function lookupByJoinCode(string $rawKey): ?Classroom
    {
        $key = Classroom::normalizeJoinCode($rawKey);

        if ($key === '') {
            return null;
        }

        return Classroom::query()->where('join_code', $key)->first();
    }

    public function join(User $student, string $rawKey): Classroom
    {
        $classroom = $this->lookupByJoinCode($rawKey);

        if ($classroom === null) {
            throw ValidationException::withMessages([
                'key' => 'That class key does not match any class. Check it with your instructor.',
            ]);
        }

        ClassroomMembership::query()->firstOrCreate(
            [
                'classroom_id' => $classroom->getKey(),
                'student_id' => $student->getKey(),
            ],
            ['joined_at' => now()],
        );

        if ($classroom->course !== null) {
            $this->enrollments->enroll($student, $classroom->course);
        }

        return $classroom;
    }

    /** Admins read every class; the admin console never writes classes. */
    public function forAdmin(): Collection
    {
        return Classroom::query()
            ->with(['instructor:id,name', 'course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions'])
            ->withCount('memberships')
            ->orderByDesc('id')
            ->get();
    }

    /** Instructors and students are routed to their surface after sign-in. */
    public function dashboardFor(User $user): string
    {
        return match ($user->role) {
            UserRole::Admin => route('admin.dashboard'),
            UserRole::Instructor => route('instructor.dashboard'),
            UserRole::Student => route('student.home'),
        };
    }
}
