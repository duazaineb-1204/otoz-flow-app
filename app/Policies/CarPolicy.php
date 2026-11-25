<?php

namespace App\Policies;

use App\Models\Car;
use App\Models\User;

/**
 * Any active Ops user works on cars, as in the reference (no roles).
 * Narrower rules (admin-only reopen, creator-only task delete …) live with
 * their own features.
 */
class CarPolicy
{
    public function view(User $user, Car $car): bool
    {
        return $user->isActive();
    }

    public function create(User $user): bool
    {
        return $user->isActive();
    }

    /**
     * Identity edits on active cars only; a closed car's record stays as it
     * was (design: Edit identity shows only while the car is active).
     */
    public function update(User $user, Car $car): bool
    {
        return $user->isActive() && $car->lifecycle_status === Car::LIFECYCLE_ACTIVE;
    }

    /**
     * Internal claims (and the recycle claim) are worked while the car is
     * active, and after it is Partially Completed.
     */
    public function workClaims(User $user, Car $car): bool
    {
        return $user->isActive()
            && in_array($car->lifecycle_status, [Car::LIFECYCLE_ACTIVE, Car::LIFECYCLE_PARTIAL], true);
    }

    /** Releasing a cancellation (the action checks the stage). */
    public function release(User $user, Car $car): bool
    {
        return $user->isActive() && $car->lifecycle_status === Car::LIFECYCLE_CANCELLED;
    }
}
