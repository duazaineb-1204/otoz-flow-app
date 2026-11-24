<?php

use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

it('invites the first admin and prints the link', function () {
    $this->artisan('flow:invite', ['email' => 'Owner@Example.com', '--name' => 'Owner', '--admin' => true])
        ->expectsOutputToContain('Invited owner@example.com as an admin')
        ->expectsOutputToContain(url('/invite/'))
        ->assertSuccessful();

    $invitation = Invitation::sole();
    expect($invitation->email)->toBe('owner@example.com')
        ->and($invitation->is_admin)->toBeTrue()
        ->and($invitation->invited_by_user_id)->toBeNull();

    Notification::assertSentTimes(InvitationNotification::class, 1);
});

it('refuses an address that already has an account', function () {
    User::factory()->create(['email' => 'owner@example.com']);

    $this->artisan('flow:invite', ['email' => 'owner@example.com'])->assertFailed();

    expect(Invitation::count())->toBe(0);
});

it('refuses something that is not an email', function () {
    $this->artisan('flow:invite', ['email' => 'not-an-email'])->assertFailed();

    expect(Invitation::count())->toBe(0);
});
