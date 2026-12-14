<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast channels
|--------------------------------------------------------------------------
|
| These channels are authorised through /broadcasting/auth by Laravel Echo.
| Each signed-in user may listen on the private channel named after their
| own account. Notifications are delivered to that channel so a student who
| is inside a live class receives assignment and session alerts at once.
|
*/

Broadcast::channel('App.Models.User.{id}', static function (User $user, int $id): bool {
    return (int) $user->getKey() === $id;
});
