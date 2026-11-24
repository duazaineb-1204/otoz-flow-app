<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Invitations\SendInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\InvitationStoreRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TeamInvitationController extends Controller
{
    public function store(InvitationStoreRequest $request, SendInvitation $send): RedirectResponse
    {
        $send->handle(
            $request->validated('email'),
            $request->validated('name'),
            $request->boolean('is_admin'),
            $request->user(),
        );

        return to_route('team.index')->with('status', 'invitation-sent');
    }

    /**
     * Send a fresh link (new token, new 7 days). The old link stops working.
     */
    public function resend(Request $request, Invitation $invitation, SendInvitation $send): RedirectResponse
    {
        Gate::authorize('resend', $invitation);

        if (User::query()->where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages([
                'invitation' => __('This person already has an account.'),
            ]);
        }

        $send->handle($invitation->email, $invitation->name, $invitation->is_admin, $request->user());

        // An expired link isn't revoked by sending again, so revoke it here.
        if ($invitation->revoked_at === null) {
            $invitation->revoked_at = now();
            $invitation->save();
        }

        return to_route('team.index')->with('status', 'invitation-sent');
    }

    public function destroy(Invitation $invitation): RedirectResponse
    {
        Gate::authorize('delete', $invitation);

        $invitation->revoked_at = now();
        $invitation->save();

        return to_route('team.index')->with('status', 'invitation-revoked');
    }
}
