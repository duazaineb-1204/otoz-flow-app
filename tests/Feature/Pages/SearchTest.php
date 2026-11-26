<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('finds cars by folder or chassis for the command palette', function () {
    $user = User::factory()->create();
    Car::factory()->create(['folder_no' => '26-401', 'chassis_no' => 'GRS210-0001234']);
    Car::factory()->create(['folder_no' => '26-402', 'chassis_no' => 'ZVW30-9999999', 'lifecycle_status' => 'cancelled']);

    $this->actingAs($user)->getJson(route('search', ['q' => '26-40']))->assertOk()->assertJsonCount(2, 'cars');
    $this->actingAs($user)->getJson(route('search', ['q' => 'GRS210']))->assertJsonPath('cars.0.folderNo', '26-401');
    // A one-letter query lists the first active cars (the palette's Cars section).
    $this->actingAs($user)->getJson(route('search', ['q' => 'x']))->assertJsonPath('cars.0.folderNo', '26-401');
    auth()->logout();
    $this->getJson(route('search', ['q' => '26']))->assertUnauthorized();
});
