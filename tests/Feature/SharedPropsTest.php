<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// A page prop with the same name as a shared one (preferences, stages,
// auth …) replaces it, and the page loses its language or stage list.
it('keeps the shared preferences and stages on every page', function (string $route) {
    $user = User::factory()->create();
    $user->forceFill(['locale' => 'ja'])->save();

    $this->actingAs($user)->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('preferences.locale', 'ja')
            ->has('stages.0.label'));
})->with([
    'dashboard', 'board', 'cars.index', 'finance.chase', 'shipments', 'outcomes', 'analytics',
    'alerts', 'alerts.settings', 'intercom', 'team', 'messages', 'copilot', 'help', 'scan',
]);
