<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin overview: one screen with the platform counts and the newest accounts.
 */
class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        // One grouped query per dimension instead of one COUNT(*) per bucket.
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
                'classrooms' => (int) Classroom::query()->count(),
                'sessions' => (int) CallSession::query()->count(),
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
