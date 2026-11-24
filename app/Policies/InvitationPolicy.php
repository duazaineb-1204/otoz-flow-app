<?php

namespace App\Policies;

use App\Models\Invitation;
use App\Models\User;

/**
 * Only active admins manage who has access.
 */
class InvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function resend(User $user, Invitation $invitation): bool
    {
        return $user->isActiveAdmin() && $invitation->accepted_at === null;
    }

    public function delete(User $user, Invitation $invitation): bool
    {
        return $user->isActiveAdmin() && $invitation->isPending();
    }
}
