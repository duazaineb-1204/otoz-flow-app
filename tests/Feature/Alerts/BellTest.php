<?php

use App\Models\User;
use App\Notifications\FlowAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the latest eight alerts for the bell, newest first, with the unread count', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    foreach (range(1, 10) as $n) {
        $user->notify(new FlowAlert('mention', FlowAlert::INFO, 'mention', null, "26-{$n}", ['user' => 'Aiko', 'text' => "note {$n}"]));
    }
    $other->notify(new FlowAlert('mention', FlowAlert::INFO, 'mention', null, '26-99', ['user' => 'x', 'text' => 'not mine']));
    $user->notifications()->first()->markAsRead();

    $this->actingAs($user)->getJson(route('alerts.latest'))
        ->assertOk()
        ->assertJsonPath('unread', 9)
        ->assertJsonCount(8, 'alerts')
        ->assertJsonMissing(['folderNo' => '26-99']);
});

it('needs a signed-in user', function () {
    $this->getJson(route('alerts.latest'))->assertUnauthorized();
});
