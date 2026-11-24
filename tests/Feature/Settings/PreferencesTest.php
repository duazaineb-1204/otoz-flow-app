<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('starts new accounts in English, system theme, Basic mode', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('preferences', [
            'locale' => 'en',
            'theme' => 'system',
            'uiMode' => 'basic',
        ]));
});

it('saves language, theme and mode on the account', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('appearance.edit'))
        ->patch(route('preferences.update'), [
            'locale' => 'ja',
            'theme' => 'dark',
            'ui_mode' => 'advanced',
        ])
        ->assertRedirect(route('appearance.edit'));

    $user->refresh();
    expect($user->locale)->toBe('ja')
        ->and($user->theme)->toBe('dark')
        ->and($user->ui_mode)->toBe('advanced');
});

it('saves one preference at a time, leaving the others', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('preferences.update'), ['theme' => 'light']);

    $user->refresh();
    expect($user->theme)->toBe('light')
        ->and($user->locale)->toBe('en')
        ->and($user->ui_mode)->toBe('basic');
});

it('also sets the theme and language cookies, for the sign-in pages', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('preferences.update'), ['locale' => 'ja', 'theme' => 'dark'])
        ->assertCookie('locale', 'ja', encrypted: false)
        ->assertCookie('appearance', 'dark', encrypted: false);
});

it('refuses values it does not know', function (string $field, string $value) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('preferences.update'), [$field => $value])
        ->assertSessionHasErrors($field);

    expect($user->fresh()->only('locale', 'theme', 'ui_mode'))
        ->toBe(['locale' => 'en', 'theme' => 'system', 'ui_mode' => 'basic']);
})->with([
    ['locale', 'fr'],
    ['theme', 'sepia'],
    ['ui_mode', 'expert'],
]);

it('requires signing in to save', function () {
    $this->patch(route('preferences.update'), ['locale' => 'ja'])
        ->assertRedirect(route('login'));
});

it('renders the page in the saved language and theme from the first byte', function () {
    $user = User::factory()->create();
    $user->forceFill(['locale' => 'ja', 'theme' => 'dark'])->save();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('<html lang="ja" class="dark">', escape: false);
});

it('gives guests the language and theme from their cookies', function () {
    $this->withUnencryptedCookies(['locale' => 'ja', 'appearance' => 'dark'])
        ->get(route('login'))
        ->assertSee('<html lang="ja" class="dark">', escape: false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('preferences.locale', 'ja')
            ->where('preferences.theme', 'dark'));
});

it('ignores a cookie value it does not know', function () {
    $this->withUnencryptedCookies(['locale' => 'xx', 'appearance' => 'neon'])
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preferences.locale', 'en')
            ->where('preferences.theme', 'system'));
});

it('shows the Language & look page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('appearance.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Appearance'));
});

it('remembers a collapsed rail', function () {
    $this->actingAs(User::factory()->create())
        ->withUnencryptedCookies(['rail_collapsed' => 'true'])
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('railCollapsed', true));
});
