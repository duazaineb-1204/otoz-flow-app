<?php

namespace App\Actions\Invitations;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcceptInvitation
{
    /**
     * Create the invited user. The invitation link proved they own the email
     * address, so the account starts verified.
     *
     * @param  array{name: string, password: string}  $input
     */
    public function handle(Invitation $invitation, array $input): User
    {
        return DB::transaction(function () use ($invitation, $input) {
            // Lock the row so the same link can't be used twice at once.
            $invitation = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if (! $invitation->isPending()) {
                throw ValidationException::withMessages([
                    'name' => __('This invitation can no longer be used.'),
                ]);
            }

            if (User::query()->where('email', $invitation->email)->exists()) {
                throw ValidationException::withMessages([
                    'name' => __('An account already exists for :email. Sign in instead.', ['email' => $invitation->email]),
                ]);
            }

            $user = new User([
                'name' => $input['name'],
                'email' => $invitation->email,
                'password' => $input['password'],
            ]);
            $user->is_admin = $invitation->is_admin;
            $user->email_verified_at = now();
            $user->save();

            $invitation->accepted_at = now();
            $invitation->accepted_user_id = $user->id;
            $invitation->save();

            return $user;
        });
    }
}
