<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->user = User::factory()->create());

/** A car with every stage before `$stage` done. */
function carAt(string $stage, array $attributes = []): Car
{
    $car = Car::factory()->create($attributes);
    $car->carSale()->updateOrCreate([], ['inspection_required' => 'no', 'accessories_required' => 'no']);
    foreach (['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance', 'bl_release'] as $done) {
        if ($done === $stage) {
            break;
        }
        $car->completions()->create(['stage' => $done, 'completed_at' => now()]);
    }

    return $car;
}

it('lists the cars at Finance with payment, and flags Fully Paid by hand', function () {
    $waiting = carAt('finance', ['folder_no' => '26-201']);
    $waiting->finance()->updateOrCreate([], ['payment_status' => 'partially_paid', 'payment_percentage' => 40]);
    carAt('forwarder');
    $paid = carAt('bl_release');
    $paid->finance()->updateOrCreate([], ['payment_status' => 'fully_paid', 'payment_percentage' => 100])
        ->forceFill(['payment_source' => 'manual'])->save();

    $this->actingAs($this->user)->get(route('finance.chase'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('finance/Index')
            ->has('cars', 1)
            ->where('cars.0.folderNo', '26-201')
            ->where('cars.0.percentage', 40)
            ->where('fullyPaidByHand', 1));
});

it('groups cars at Forwarder or later by vessel', function () {
    foreach (['26-301' => 'MV Ocean Star', '26-302' => 'MV Ocean Star', '26-303' => null] as $folder => $vessel) {
        $car = Car::factory()->create(['folder_no' => $folder, 'current_stage' => 4]);
        $car->forwarder()->updateOrCreate([], ['vessel_name' => $vessel, 'etd' => '2026-12-01']);
    }
    Car::factory()->create(['current_stage' => 2]);

    $this->actingAs($this->user)->get(route('shipments'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('shipments/Index')
            ->where('total', 3)
            ->where('vessels.0.vessel', 'MV Ocean Star')
            ->has('vessels.0.cars', 2)
            ->where('vessels.1.vessel', null));
});
