<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Invitations\AcceptInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    /**
     * Show the "join" form, or why the link can't be used.
     */
    public function show(string $token): Response
    {
        $invitation = Invitation::findByToken($token);

        if ($invitation === null || ! $invitation->isPending()) {
            return $this->invalid($invitation);
        }

        return Inertia::render('auth/AcceptInvitation', [
            'token' => $token,
            'email' => $invitation->email,
            'name' => $invitation->name,
            'expiresAt' => $invitation->expires_at->toIso8601String(),
        ]);
    }

    /**
     * Create the account from the invitation and sign the new user in.
     */
    public function store(AcceptInvitationRequest $request, string $token, AcceptInvitation $accept): RedirectResponse|Response
    {
        $invitation = Invitation::findByToken($token);

        if ($invitation === null || ! $invitation->isPending()) {
            return $this->invalid($invitation);
        }

        $user = $accept->handle($invitation, $request->validated());

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('dashboard');
    }

    private function invalid(?Invitation $invitation): Response
    {
        return Inertia::render('auth/InvalidInvitation', [
            'reason' => $invitation?->status() ?? 'not_found',
        ]);
    }
}
