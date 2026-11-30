<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Group;
use App\Models\ModerationFlag;
use App\Models\PostMedia;
use App\Models\Question;
use App\Models\User;
use App\Support\HumanTime;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin overview: one screen with the platform counts, community health and
 * the newest accounts. A short moderation feed puts the review queue one click
 * away without leaving the page an administrator opens first.
 */
class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        return Inertia::render('Admin/Dashboard', [
            'counts' => [
                'users' => (int) User::query()->count(),
                'instructors' => (int) User::query()->where('role', UserRole::Instructor->value)->count(),
                'students' => (int) User::query()->where('role', UserRole::Student->value)->count(),
                'admins' => (int) User::query()->where('role', UserRole::Admin->value)->count(),
                'courses' => (int) Course::query()->count(),
                'classrooms' => (int) Classroom::query()->count(),
                'posts' => (int) Question::query()->count(),
                'answers' => (int) Answer::query()->count(),
                'groups' => (int) Group::query()->count(),
                'photos' => (int) PostMedia::query()->count(),
                'sessions' => (int) CallSession::query()->count(),
                'new_users' => (int) User::query()->where('created_at', '>=', now()->subDays(7))->count(),
                'hidden_posts' => (int) Question::query()->whereNotNull('hidden_at')->count(),
            ],
            'moderation' => [
                'pending' => (int) ModerationFlag::query()->pending()->count(),
                'hidden' => (int) ModerationFlag::query()->where('status', ModerationFlag::STATUS_HIDDEN)->count(),
                'reviews_today' => (int) ModerationFlag::query()
                    ->whereNotNull('reviewed_at')
                    ->where('reviewed_at', '>=', now()->startOfDay())
                    ->count(),
            ],
            'recentFlags' => ModerationFlag::query()
                ->pending()
                ->latest()
                ->limit(4)
                ->get()
                ->map(static fn (ModerationFlag $flag): array => [
                    'id' => (int) $flag->getKey(),
                    'kind' => $flag->kind(),
                    'risk' => (int) $flag->risk,
                    'decision' => $flag->decision,
                    'title' => (string) ($flag->snapshot['title'] ?? 'Removed content'),
                    'author' => (string) ($flag->snapshot['author'] ?? 'Former member'),
                    'created_at' => HumanTime::ago($flag->created_at),
                ])
                ->all(),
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
