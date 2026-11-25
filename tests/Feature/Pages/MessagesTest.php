<?php

use App\Models\ChatChannel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows # general by default and posts to a channel', function () {
    $user = User::factory()->create();
    $general = ChatChannel::query()->where('key', 'general')->firstOrFail();

    $this->actingAs($user)->post(route('messages.store', $general), ['body' => 'Hello team'])->assertRedirect();

    $this->actingAs($user)->get(route('messages'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('team/Messages')
            ->has('channels', 4)
            ->where('active.key', 'general')
            ->where('messages.0.body', 'Hello team'));
});

it('starts one direct conversation per pair, hidden from others, and alerts the other person', function () {
    [$ana, $ben, $cy] = User::factory()->count(3)->create();

    $this->actingAs($ana)->post(route('messages.direct', $ben))->assertRedirect();
    $this->actingAs($ben)->post(route('messages.direct', $ana))->assertRedirect();
    $direct = ChatChannel::query()->where('kind', ChatChannel::DIRECT)->sole();

    $this->actingAs($ana)->post(route('messages.store', $direct), ['body' => 'Lot 40211?'])->assertRedirect();
    expect($ben->notifications()->count())->toBe(1);

    $this->actingAs($cy)->get(route('messages', $direct))->assertForbidden();
    $this->actingAs($cy)->post(route('messages.store', $direct), ['body' => 'x'])->assertForbidden();
});
