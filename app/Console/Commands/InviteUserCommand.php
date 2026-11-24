<?php

namespace App\Console\Commands;

use App\Actions\Invitations\SendInvitation;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * How the first admin gets in: there is no open registration, so someone
 * with server access sends an invitation. Nobody types a password here;
 * the invited person sets their own on the invitation page.
 */
#[Signature('flow:invite {email : Email address to invite} {--name= : Their name, pre-filled on the form} {--admin : Make them an admin}')]
#[Description('Invite someone to OTOZ Flow and print their invitation link')]
class InviteUserCommand extends Command
{
    public function handle(SendInvitation $send): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $validator = Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->components->error($validator->errors()->first('email'));

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->components->error("{$email} already has an account.");

            return self::FAILURE;
        }

        $url = $send->handle($email, $this->option('name'), (bool) $this->option('admin'), null);

        $this->components->info(sprintf(
            'Invited %s%s. The link works once and expires in %d days:',
            $email,
            $this->option('admin') ? ' as an admin' : '',
            Invitation::VALID_DAYS,
        ));
        $this->line($url);

        return self::SUCCESS;
    }
}
