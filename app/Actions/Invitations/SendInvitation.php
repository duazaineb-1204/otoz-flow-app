<?php

namespace App\Actions\Invitations;

use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class SendInvitation
{
    /**
     * Create an invitation and email its link. Any earlier pending invitation
     * for the same address is revoked, so only the newest link works.
     *
     * Returns the link, so the console command can print it.
     */
    public function handle(string $email, ?string $name, bool $isAdmin, ?User $invitedBy): string
    {
        $email = Str::lower(trim($email));
        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($email, $name, $isAdmin, $invitedBy, $token) {
            Invitation::query()
                ->where('email', $email)
                ->pending()
                ->update(['revoked_at' => now()]);

            return Invitation::create([
                'email' => $email,
                'name' => $name !== null && trim($name) !== '' ? trim($name) : null,
                'is_admin' => $isAdmin,
                'token_hash' => Invitation::hashToken($token),
                'invited_by_user_id' => $invitedBy?->id,
                'expires_at' => now()->addDays(Invitation::VALID_DAYS),
            ]);
        });

        $url = route('invitation.show', ['token' => $token]);

        Notification::route('mail', $email)
            ->notify(new InvitationNotification($invitation, $url));

        return $url;
    }
}
