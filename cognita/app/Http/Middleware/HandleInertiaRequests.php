<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

/**
 * Shares data that every Inertia page needs, including the signed-in user,
 * flash messages, and the application name.
 */
class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    /**
     * Returns the current asset version from the parent Inertia middleware.
     *
     * @param  Request  $request  Current request.
     * @return ?string Asset version, or null when none is set.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Returns the shared Inertia data for every page: the application name,
     * the signed-in user, and flash messages.
     *
     * Loads the user roles relation when a user is signed in and caches the
     * unread notification count briefly. No database records are written.
     *
     * @param  Request  $request  Current request.
     * @return array<string, mixed> Shared data with `appName`, `auth`, and `flash` keys, plus the parent shared data.
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        $user?->loadMissing('roles');

        $reverb = config('broadcasting.connections.reverb', []);

        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'broadcasting' => [
                'enabled' => config('broadcasting.default') === 'reverb' && ($reverb['key'] ?? null) !== null,
                'key' => $reverb['key'] ?? null,
                'host' => $reverb['options']['host'] ?? null,
                'port' => (int) ($reverb['options']['port'] ?? 8080),
                'scheme' => $reverb['options']['scheme'] ?? 'http',
            ],
            'notifications' => [
                'unread' => $user === null ? 0 : $this->unreadNotificationCount($user),
            ],
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => (int) $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'roles' => $user->roles->pluck('name')->all() ?: [$user->role->value],
                    'role_label' => $user->role->label(),
                    'initials' => $user->initials(),
                    'avatar_url' => $user->avatarUrl(),
                ],
            ],
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
            ],
        ];
    }

    private function unreadNotificationCount(User $user): int
    {
        return (int) Cache::remember(
            'users:'.$user->getKey().':unread-notifications',
            now()->addSeconds(5),
            static fn (): int => $user->unreadNotifications()->count(),
        );
    }
}
