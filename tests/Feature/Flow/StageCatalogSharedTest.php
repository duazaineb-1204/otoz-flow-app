<?php

use App\Models\User;
use App\Support\StageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('sends the stage catalogue with every page', function (bool $signedIn) {
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    $this->get($signedIn ? route('dashboard') : route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('stages', 11)
            ->where('stages.0.key', 'car_sale')
            ->where('stages.2.number', null)
            ->where('stages.10.label', 'Completed'));
})->with(['signed in' => true, 'guest' => false]);

it('allows cancelling from Car Sale (0) to Forwarder (4) only', function () {
    expect(array_map(StageCatalog::isCancellable(...), range(0, 9)))
        ->toBe([true, true, true, true, true, false, false, false, false, false]);
});
