<?php

namespace App\Policies;

use App\Models\User;

/**
 * Any active Ops user works on cars, as in the reference (no roles).
 * Narrower rules (admin-only reopen, creator-only task delete …) live with
 * their own features.
 */
class CarPolicy
{
    public function create(User $user): bool
    {
        return $user->isActive();
    }
}
