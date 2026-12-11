<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\CourseStatus;
use App\Enums\LiveSessionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows platform counts and the most recent user accounts to
 * administrators.
 */
class DashboardController extends Controller
{
    /**
     * Shows platform counts and the most recent user accounts to
     * administrators.
     *
     * No database records are written.
     *
     * @return Response Inertia response rendering `Admin/Dashboard` with payload keys `counts` and `recentUsers`. `counts` contains users, instructors, students, admins, courses, published_courses, classrooms, lessons, enrollments, sessions, sessions_this_week, live_now, and new_users.
     */
    public function __invoke(): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        // Grouped queries return counts for every value in one query.
        // The remaining counts use single count queries.
        $usersByRole = User::query()->selectRaw('role, count(*) as aggregate')->groupBy('role')->pluck('aggregate', 'role');
        $coursesByStatus = Course::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $bucket = static fn ($grouped, string $key): int => (int) ($grouped[$key] ?? 0);

        return Inertia::render('Admin/Dashboard', [
            'counts' => [
                'users' => (int) $usersByRole->sum(),
                'instructors' => $bucket($usersByRole, UserRole::Instructor->value),
                'students' => $bucket($usersByRole, UserRole::Student->value),
                'admins' => $bucket($usersByRole, UserRole::Admin->value),
                'courses' => (int) $coursesByStatus->sum(),
                'published_courses' => $bucket($coursesByStatus, CourseStatus::Published->value),
                'classrooms' => (int) Classroom::query()->count(),
                'lessons' => (int) Lesson::query()->count(),
                'enrollments' => (int) Enrollment::query()->count(),
                'sessions' => (int) CallSession::query()->count(),
                'sessions_this_week' => (int) CallSession::query()
                    ->where('created_at', '>=', now()->subDays(7))
                    ->count(),
                'live_now' => (int) CallSession::query()
                    ->where('status', LiveSessionStatus::Live->value)
                    ->whereNull('ended_at')
                    ->count(),
                'new_users' => (int) User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'recentUsers' => User::query()
                ->latest()
                ->limit(8)
                ->get(['id', 'name', 'email', 'role', 'created_at'])
                ->map(static fn (User $user): array => [
                    'id' => (int) $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'created_at' => $user->created_at?->toDateString(),
                ])
                ->values()
                ->all(),
        ]);
    }
}
