<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    /**
     * Show who has access, and the invitations not yet accepted.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Invitation::class);

        $actor = $request->user();

        $members = User::query()
            ->orderByRaw('deactivated_at is not null')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'isAdmin' => $user->is_admin,
                'isActive' => $user->isActive(),
                'isMe' => $actor->is($user),
                'canDeactivate' => $actor->can('deactivate', $user),
                'canReactivate' => $actor->can('reactivate', $user),
            ]);

        // Pending and expired links; accepted and revoked ones are history.
        $invitations = Invitation::query()
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->with('invitedBy:id,name')
            ->latest()
            ->get()
            ->map(fn (Invitation $invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'name' => $invitation->name,
                'isAdmin' => $invitation->is_admin,
                'status' => $invitation->status(),
                'invitedBy' => $invitation->invitedBy?->name,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
            ]);

        return Inertia::render('settings/Team', [
            'members' => $members,
            'invitations' => $invitations,
            'status' => $request->session()->get('status'),
        ]);
    }
}
