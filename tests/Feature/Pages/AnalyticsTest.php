<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('sends the active cars with sale, payment and age, and the stage targets', function () {
    $car = Car::factory()->create(['purchase_date' => '2026-10-01', 'sale_price' => 1000000, 'sale_currency' => 'JPY']);
    $car->finance()->updateOrCreate([], ['payment_status' => 'partially_paid', 'payment_percentage' => 40]);
    Car::factory()->create(['lifecycle_status' => 'cancelled']);

    $this->actingAs(User::factory()->create())->get(route('analytics'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('analytics/Index')
            ->has('cars', 1)
            ->where('cars.0.purchased', '2026-10-01')
            ->where('cars.0.sale', ['amount' => 1000000, 'currency' => 'JPY'])
            ->where('cars.0.paidPercent', 40)
            ->has('stageTargets', 11));
});
