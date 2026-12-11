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
 * Resolves classroom access for the current user.
 *
 * Controllers, services and call token requests resolve a classroom through this service. The service is the single place that decides whether a user may access a classroom. A classroom that does not exist returns HTTP 404. A classroom that the user may not access returns HTTP 403.
 */
class ClassroomAccess
{
    /** Creates the service with the course enrollment service. */
    public function __construct(
        private CourseEnrollmentService $enrollments,
    ) {}

    public const ROLE_HOST = 'host';

    public const ROLE_PARTICIPANT = 'participant';

    /** Returns the classrooms owned by the instructor, newest first, with membership counts. This method reads from the database. */
    public function forInstructor(User $instructor): Collection
    {
        return Classroom::query()
            ->with('course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions')
            ->withCount('memberships')
            ->ownedBy($instructor)
            ->orderByDesc('id')
            ->get();
    }

    /** Returns the classrooms that the student has joined, newest first. If a key is given, the classroom with that join code is also included. This method reads from the database. */
    public function forStudent(User $student, string $key = ''): Collection
    {
        $key = trim($key);

        return Classroom::query()
            ->with([
                'course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions',
                'instructor:id,name',
                // Only the current student's membership and enrollments are loaded, to avoid one query per classroom card.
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
     * Returns the classroom for a join code entered by a student, or null if no classroom matches. The code is normalized before lookup. This method reads from the database.
     */
    public function lookupByJoinCode(string $rawKey): ?Classroom
    {
        $key = Classroom::normalizeJoinCode($rawKey);

        if ($key === '') {
            return null;
        }

        return Classroom::query()->where('join_code', $key)->first();
    }

    /**
     * Joins a student to a classroom using a join code. Joining is idempotent. Entering the code again returns the same classroom and does not create a duplicate membership. Creates a membership record in the database and enrolls the student in the classroom course if the classroom has a course.
     *
     * @throws ValidationException when the join code does not match a classroom
     */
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

    /** Returns all classrooms for the admin console, newest first, with membership counts. This method reads from the database. It does not create or modify classrooms. */
    public function forAdmin(): Collection
    {
        return Classroom::query()
            ->with(['instructor:id,name', 'course:id,title,is_paid,price_cents,currency,payment_url,payment_instructions'])
            ->withCount('memberships')
            ->orderByDesc('id')
            ->get();
    }

    /** Returns the dashboard route for the user role after sign-in. */
    public function dashboardFor(User $user): string
    {
        return match ($user->role) {
            UserRole::Admin => route('admin.dashboard'),
            UserRole::Instructor => route('instructor.dashboard'),
            UserRole::Student => route('student.home'),
        };
    }
}
