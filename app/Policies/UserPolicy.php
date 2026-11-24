<?php

namespace App\Policies;

use App\Models\User;

/**
 * Removing and restoring access. Admins can't deactivate themselves, so at
 * least one active admin (the one acting) always remains.
 */
class UserPolicy
{
    public function deactivate(User $actor, User $member): bool
    {
        return $actor->isActiveAdmin()
            && $actor->isNot($member)
            && $member->isActive();
    }

    public function reactivate(User $actor, User $member): bool
    {
        return $actor->isActiveAdmin() && ! $member->isActive();
    }
}
