<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows Help & words with the stage catalogue', function () {
    $this->actingAs(User::factory()->create())->get(route('help'))
        ->assertInertia(fn (Assert $page) => $page->component('help/Index')->has('stages', 11));
});
