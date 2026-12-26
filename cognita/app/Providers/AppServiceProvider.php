<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\RealtimeProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\DevCommands;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RealtimeProvider::class, function (Application $app): RealtimeProvider {
            $driver = (string) config('services.realtime.driver', 'livekit');
            $class = config("services.realtime.drivers.{$driver}");

            if (! is_string($class) || ! class_exists($class)) {
                throw new RuntimeException(
                    "The realtime driver [{$driver}] is not registered. Add it to config/services.php.",
                );
            }

            return $app->make($class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $forgetUnreadCount = static function (DatabaseNotification $notification): void {
            Cache::forget('users:'.$notification->notifiable_id.':unread-notifications');
        };

        DatabaseNotification::created($forgetUnreadCount);
        DatabaseNotification::updated($forgetUnreadCount);
        DatabaseNotification::deleted($forgetUnreadCount);

        // Run the Reverb websocket server alongside the web server, queue,
        // logs, and Vite when the development processes are started.
        if ($this->app->runningInConsole()) {
            DevCommands::artisan('reverb:start', 'reverb');
            DevCommands::artisan('octane:start', 'server');
        }
    }
}
