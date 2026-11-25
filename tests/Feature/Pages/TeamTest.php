<?php

use App\Models\Car;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('lists people with office, role, online state and current work', function () {
    $aiko = User::factory()->create(['name' => 'Aiko Sato', 'office' => 'japan', 'title' => 'Inland & yard', 'last_seen_at' => now()->subMinute()]);
    User::factory()->create(['name' => 'Gone', 'deactivated_at' => now()]);
    Car::factory()->count(2)->create(['owner_id' => $aiko->id]);
    $task = Task::query()->create(['title' => 'x', 'type' => 'call', 'completion_rule' => 'any', 'due_on' => now()->addDay(), 'status' => 'open']);
    $task->assignees()->create(['user_id' => $aiko->id, 'status' => 'pending']);

    $this->actingAs($aiko)->get(route('team'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('team/Index')
            ->has('people', 1)
            ->where('people.0.office', 'japan')
            ->where('people.0.title', 'Inland & yard')
            ->where('people.0.online', true)
            ->where('people.0.cars', 2)
            ->where('people.0.tasks', 1));
});

it('lets people set their office and role on their profile', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name, 'email' => $user->email, 'office' => 'pakistan', 'title' => 'Finance',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->only('office', 'title'))->toBe(['office' => 'pakistan', 'title' => 'Finance']);

    $this->actingAs($user)->patch(route('profile.update'), ['name' => $user->name, 'email' => $user->email, 'office' => 'mars'])
        ->assertSessionHasErrors('office');
});

it('records when a person was last active', function () {
    $user = User::factory()->create(['last_seen_at' => null]);

    $this->actingAs($user)->get(route('dashboard'));

    expect($user->fresh()->last_seen_at)->not->toBeNull();
});
