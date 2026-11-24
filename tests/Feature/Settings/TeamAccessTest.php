<?php

use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

describe('who can manage access', function () {
    it('lets admins open the page', function () {
        $this->actingAs($this->admin)
            ->get(route('team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Team')
                ->where('auth.can.manageTeam', true));
    });

    it('keeps everyone else out', function () {
        $member = User::factory()->create();
        $invitation = Invitation::factory()->create();

        $this->actingAs($member);

        $this->get(route('team.index'))->assertForbidden();
        $this->post(route('team.invitations.store'), ['email' => 'x@example.com'])->assertForbidden();
        $this->post(route('team.invitations.resend', $invitation))->assertForbidden();
        $this->delete(route('team.invitations.destroy', $invitation))->assertForbidden();
        $this->post(route('team.members.deactivate', $this->admin))->assertForbidden();

        expect($this->admin->fresh()->isActive())->toBeTrue();
        Notification::assertNothingSent();
    });

    it('hides the nav item from non-admins', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manageTeam', false));
    });

    it('requires signing in', function () {
        auth()->logout();
        $this->get(route('team.index'))->assertRedirect(route('login'));
    });
});

describe('invitations', function () {
    it('sends an invitation email with a working link', function () {
        $this->actingAs($this->admin)
            ->post(route('team.invitations.store'), [
                'email' => '  Aiko@Example.com ',
                'name' => 'Aiko Sato',
                'is_admin' => true,
            ])
            ->assertRedirect(route('team.index'))
            ->assertSessionHas('status', 'invitation-sent');

        $invitation = Invitation::sole();
        expect($invitation->email)->toBe('aiko@example.com')
            ->and($invitation->name)->toBe('Aiko Sato')
            ->and($invitation->is_admin)->toBeTrue()
            ->and($invitation->invited_by_user_id)->toBe($this->admin->id)
            ->and($invitation->expires_at->diffInDays(now()->addDays(7)))->toBeLessThan(1);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            InvitationNotification::class,
            function (InvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($invitation) {
                $token = basename($notification->url);

                return $notifiable->routes['mail'] === 'aiko@example.com'
                    && Invitation::findByToken($token)?->is($invitation);
            },
        );
    });

    it('never stores the token itself', function () {
        $this->actingAs($this->admin)->post(route('team.invitations.store'), ['email' => 'aiko@example.com']);

        Notification::assertSentTo(new AnonymousNotifiable, InvitationNotification::class,
            function (InvitationNotification $notification) {
                $token = basename($notification->url);

                return Invitation::where('token_hash', $token)->doesntExist()
                    && Invitation::where('token_hash', hash('sha256', $token))->exists();
            });
    });

    it('validates the email', function (mixed $email) {
        $this->actingAs($this->admin)
            ->post(route('team.invitations.store'), ['email' => $email])
            ->assertSessionHasErrors('email');

        expect(Invitation::count())->toBe(0);
    })->with(['missing' => [''], 'not an email' => ['not-an-email']]);

    it('refuses someone who already has an account', function () {
        User::factory()->create(['email' => 'aiko@example.com']);

        $this->actingAs($this->admin)
            ->post(route('team.invitations.store'), ['email' => 'aiko@example.com'])
            ->assertSessionHasErrors(['email' => 'This person already has an account.']);
    });

    it('makes earlier links for the same address stop working', function () {
        $old = Invitation::factory()->create(['email' => 'aiko@example.com']);

        $this->actingAs($this->admin)->post(route('team.invitations.store'), ['email' => 'aiko@example.com']);

        expect($old->fresh()->status())->toBe(Invitation::STATUS_REVOKED)
            ->and(Invitation::pending()->where('email', 'aiko@example.com')->count())->toBe(1);
    });

    it('sends an expired invitation again with a fresh link', function () {
        $old = Invitation::factory()->expired()->create(['email' => 'aiko@example.com', 'is_admin' => true]);

        $this->actingAs($this->admin)
            ->post(route('team.invitations.resend', $old))
            ->assertRedirect(route('team.index'));

        expect($old->fresh()->status())->toBe(Invitation::STATUS_REVOKED);
        $fresh = Invitation::pending()->where('email', 'aiko@example.com')->sole();
        expect($fresh->is_admin)->toBeTrue()
            ->and($fresh->id)->not->toBe($old->id);
        Notification::assertSentTimes(InvitationNotification::class, 1);
    });

    it('cancels a pending invitation', function () {
        $invitation = Invitation::factory()->create();

        $this->actingAs($this->admin)
            ->delete(route('team.invitations.destroy', $invitation))
            ->assertSessionHas('status', 'invitation-revoked');

        expect($invitation->fresh()->status())->toBe(Invitation::STATUS_REVOKED);
    });

    it('lists only invitations still waiting', function () {
        Invitation::factory()->create(['email' => 'pending@example.com']);
        Invitation::factory()->expired()->create(['email' => 'expired@example.com']);
        Invitation::factory()->revoked()->create(['email' => 'revoked@example.com']);
        Invitation::factory()->accepted()->create(['email' => 'accepted@example.com']);

        $this->actingAs($this->admin)
            ->get(route('team.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('invitations', 2)
                ->where('invitations', fn ($list) => collect($list)->pluck('email')->sort()->values()->all()
                    === ['expired@example.com', 'pending@example.com']));
    });
});

describe('removing and restoring access', function () {
    it('removes access and signs the person out on their next request', function () {
        $member = User::factory()->create();

        $this->actingAs($this->admin)
            ->post(route('team.members.deactivate', $member))
            ->assertSessionHas('status', 'member-deactivated');

        expect($member->fresh()->isActive())->toBeFalse();

        $this->actingAs($member->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'access-removed');
        $this->assertGuest();
    });

    it('does not let admins remove their own access', function () {
        $this->actingAs($this->admin)
            ->post(route('team.members.deactivate', $this->admin))
            ->assertForbidden();

        expect($this->admin->fresh()->isActive())->toBeTrue();
    });

    it('restores access', function () {
        $member = User::factory()->deactivated()->create();

        $this->actingAs($this->admin)
            ->post(route('team.members.reactivate', $member))
            ->assertSessionHas('status', 'member-reactivated');

        expect($member->fresh()->isActive())->toBeTrue();
    });

    it('lets a deactivated admin do nothing', function () {
        $formerAdmin = User::factory()->admin()->deactivated()->create();
        $member = User::factory()->create();

        $this->actingAs($formerAdmin)
            ->post(route('team.members.deactivate', $member))
            ->assertRedirect(route('login'));

        expect($member->fresh()->isActive())->toBeTrue();
    });
});
