<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ModerationFlag;
use App\Models\User;

/** The review queue is an administrator-only surface. */
class ModerationFlagPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdmin();
    }

    public function review(User $actor, ModerationFlag $flag): bool
    {
        return $actor->isAdmin();
    }

    public function destroy(User $actor, ModerationFlag $flag): bool
    {
        return $actor->isAdmin();
    }
}
