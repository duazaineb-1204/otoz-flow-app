<?php

use App\Models\Car;
use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $kenya = Country::factory()->create(['name' => 'Kenya']);
    $this->active = Car::factory()->create(['folder_no' => '26-101', 'chassis_no' => 'NZE161-1111111', 'destination_country_id' => $kenya->id]);
    $this->cancelled = Car::factory()->create(['folder_no' => '26-102', 'lifecycle_status' => 'cancelled', 'archived_at' => now()]);
    $this->old = Car::factory()->create(['folder_no' => '25-900', 'lifecycle_status' => 'fully_completed', 'archived_at' => now()->subMonths(20)]);
});

it('counts the lifecycle chips and lists every car', function () {
    $this->actingAs($this->user)->get(route('cars.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('cars/Index')
            ->where('cars.total', 3)
            ->where('counts.active', 1)
            ->where('counts.cancelled', 1)
            ->where('counts.fully_completed', 1)
            // The archive shows the last 18 months.
            ->where('counts.archive', 1));
});

it('searches by folder, chassis, country or everything', function (string $mode, string $q, string $folder) {
    $this->actingAs($this->user)->get(route('cars.index', ['q' => $q, 'mode' => $mode]))
        ->assertInertia(fn (Assert $page) => $page->where('cars.total', 1)->where('cars.data.0.folderNo', $folder));
})->with([
    ['folder', '26-102', '26-102'],
    ['chassis', 'NZE161', '26-101'],
    ['country', 'ken', '26-101'],
    ['all', '25-9', '25-900'],
]);

it('filters by chip and sorts', function () {
    $this->actingAs($this->user)->get(route('cars.index', ['chip' => 'cancelled']))
        ->assertInertia(fn (Assert $page) => $page->where('cars.total', 1)->where('cars.data.0.lifecycle', 'cancelled'));

    $this->actingAs($this->user)->get(route('cars.index', ['sort' => 'folder']))
        ->assertInertia(fn (Assert $page) => $page->where('cars.data.0.folderNo', '25-900'));
});
