<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class TeamMemberController extends Controller
{
    /**
     * Remove someone's access. They are signed out on their next request
     * (EnsureUserIsActive) and can't sign in again until reactivated.
     */
    public function deactivate(User $user): RedirectResponse
    {
        Gate::authorize('deactivate', $user);

        $user->deactivated_at = now();
        $user->save();

        return to_route('team.index')->with('status', 'member-deactivated');
    }

    public function reactivate(User $user): RedirectResponse
    {
        Gate::authorize('reactivate', $user);

        $user->deactivated_at = null;
        $user->save();

        return to_route('team.index')->with('status', 'member-reactivated');
    }
}
