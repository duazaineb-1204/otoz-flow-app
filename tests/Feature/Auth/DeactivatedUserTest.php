<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('refuses sign-in for a deactivated user with the right password', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors(['email' => 'Your access to '.config('app.name').' was removed. Ask an admin to restore it.']);

    $this->assertGuest();
});

it('gives a deactivated user with a wrong password the usual error, not the access one', function () {
    $user = User::factory()->deactivated()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

it('lets the user sign in again once access is restored', function () {
    $user = User::factory()->deactivated()->create();
    $user->deactivated_at = null;
    $user->save();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('shows why on the login page after being signed out', function () {
    $this->withSession(['status' => 'access-removed'])
        ->get(route('login'))
        ->assertInertia(fn ($page) => $page->where('accessRemoved', true));
});
