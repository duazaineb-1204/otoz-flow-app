<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('answers ok to a guest', function () {
    $this->getJson('/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});

it('answers ok to a signed-in user without redirecting', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});

it('is named health', function () {
    expect(route('health', absolute: false))->toBe('/health');
});

it('keeps the framework /up check', function () {
    $this->get('/up')->assertOk();
});

it('refuses POST', function () {
    $this->postJson('/health')->assertMethodNotAllowed();
});
