<?php

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function acceptInvitation(string $token, array $overrides = [])
{
    return test()->post(route('invitation.accept', $token), [
        'name' => 'Aiko Sato',
        'password' => 'a-long-password-1',
        'password_confirmation' => 'a-long-password-1',
        ...$overrides,
    ]);
}

it('shows the join form for a valid link', function () {
    Invitation::factory()->withToken('valid-token')->create([
        'email' => 'aiko@example.com',
        'name' => 'Aiko',
    ]);

    $this->get(route('invitation.show', 'valid-token'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/AcceptInvitation')
            ->where('email', 'aiko@example.com')
            ->where('name', 'Aiko'));
});

it('creates a verified account, signs in and uses up the link', function () {
    $invitation = Invitation::factory()->withToken('valid-token')->create([
        'email' => 'aiko@example.com',
        'is_admin' => true,
    ]);

    acceptInvitation('valid-token')->assertRedirect(route('dashboard'));

    $user = User::where('email', 'aiko@example.com')->sole();
    expect($user->name)->toBe('Aiko Sato')
        ->and($user->is_admin)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);

    $invitation->refresh();
    expect($invitation->accepted_at)->not->toBeNull()
        ->and($invitation->accepted_user_id)->toBe($user->id);
});

it('ignores any email sent with the form: the account uses the invited address', function () {
    Invitation::factory()->withToken('valid-token')->create(['email' => 'aiko@example.com']);

    acceptInvitation('valid-token', ['email' => 'someone-else@example.com']);

    expect(User::where('email', 'aiko@example.com')->exists())->toBeTrue()
        ->and(User::where('email', 'someone-else@example.com')->exists())->toBeFalse();
});

it('validates name and password', function () {
    Invitation::factory()->withToken('valid-token')->create();

    acceptInvitation('valid-token', [
        'name' => '',
        'password' => 'short',
        'password_confirmation' => 'different',
    ])->assertSessionHasErrors(['name', 'password']);

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

it('refuses links that cannot be used', function (string $state, string $reason) {
    Invitation::factory()->withToken('used-token')->{$state}()->create();

    $this->get(route('invitation.show', 'used-token'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/InvalidInvitation')
            ->where('reason', $reason));

    acceptInvitation('used-token')
        ->assertInertia(fn (Assert $page) => $page->component('auth/InvalidInvitation'));

    $this->assertGuest();
})->with([
    'expired' => ['expired', Invitation::STATUS_EXPIRED],
    'revoked' => ['revoked', Invitation::STATUS_REVOKED],
    'accepted' => ['accepted', Invitation::STATUS_ACCEPTED],
]);

it('says when a link does not exist', function () {
    $this->get(route('invitation.show', 'no-such-token'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/InvalidInvitation')
            ->where('reason', 'not_found'));
});

it('works only once', function () {
    Invitation::factory()->withToken('valid-token')->create();

    acceptInvitation('valid-token');
    auth()->logout();

    acceptInvitation('valid-token', ['name' => 'Second Try'])
        ->assertInertia(fn (Assert $page) => $page->component('auth/InvalidInvitation'));

    expect(User::count())->toBe(1);
});

it('refuses when an account already exists for the invited address', function () {
    User::factory()->create(['email' => 'aiko@example.com']);
    Invitation::factory()->withToken('valid-token')->create(['email' => 'aiko@example.com']);

    acceptInvitation('valid-token')->assertSessionHasErrors('name');

    expect(User::where('email', 'aiko@example.com')->count())->toBe(1);
});

it('is only for guests', function () {
    Invitation::factory()->withToken('valid-token')->create();

    $this->actingAs(User::factory()->create())
        ->get(route('invitation.show', 'valid-token'))
        ->assertRedirect();
});

it('has no open registration', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Walk In',
        'email' => 'walkin@example.com',
        'password' => 'a-long-password-1',
        'password_confirmation' => 'a-long-password-1',
    ])->assertNotFound();

    expect(User::count())->toBe(0);
});
