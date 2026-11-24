<?php

use App\Actions\Cars\CreateCar;
use App\Models\Car;
use App\Models\Country;
use App\Models\Make;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->toyota = Make::factory()->create(['name' => 'Toyota']);
});

/** A car added the way Add Car does it, entered into its stage at `$entered`. */
function boardCar(string $folder, string $entered, array $overrides = []): Car
{
    $car = app(CreateCar::class)->handle([
        'folder_no' => $folder,
        'reference_no' => "REF-{$folder}",
        'purchase_date' => '2026-11-01',
        'make_id' => test()->toyota->id,
        'chassis_no' => "CH-{$folder}",
        'purchase_price' => 500000,
        'purchase_currency' => 'JPY',
        ...$overrides,
    ], test()->user);

    $car->forceFill(['stage_entered_at' => Carbon::parse($entered, 'Asia/Tokyo')])->save();

    return $car;
}

it('shows the Board to signed-in users only', function () {
    $this->get(route('board'))->assertRedirect(route('login'));

    $this->actingAs($this->user)
        ->get(route('board'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('board/Index')->has('cars', 0));
});

it('lists active cars as cards in their stage, longest in stage first', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-24 12:00', 'Asia/Tokyo'));
    $pakistan = Country::factory()->create(['name' => 'Pakistan']);
    boardCar('26-1', '2026-11-20', ['destination_country_id' => $pakistan->id, 'registration_year' => 2019]);
    boardCar('26-2', '2026-11-16');
    $cancelled = boardCar('26-3', '2026-11-10');
    $cancelled->forceFill(['lifecycle_status' => 'cancelled'])->save();

    $this->actingAs($this->user)
        ->get(route('board'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cars', 2)
            ->where('cars.0.folderNo', '26-2')
            ->where('cars.0.days', 5)
            ->where('cars.0.late', true)
            ->where('cars.1.folderNo', '26-1')
            ->where('cars.1.days', 1)
            ->where('cars.1.late', false)
            ->where('cars.1.stage', 'car_sale')
            ->where('cars.1.target', 3)
            ->where('cars.1.make', 'Toyota')
            ->where('cars.1.year', 2019)
            ->where('cars.1.destination', 'Pakistan'));

    Carbon::setTestNow();
});

it('tells what to do next, with the stage progress', function () {
    boardCar('26-1', 'today');

    // Add Car filled import rule, inspection, accessories and "purchased":
    // 4 of Car Sale's 7 requirements.
    $this->actingAs($this->user)
        ->get(route('board'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cars.0.next', ['type' => 'missing', 'key' => 'car_sale.vehicle_check', 'more' => 2])
            ->where('cars.0.progress', 57)
            ->where('cars.0.blockers', []));
});

it('marks the viewer\'s own cars', function () {
    $mine = boardCar('26-1', 'today');
    boardCar('26-2', 'today');
    $mine->forceFill(['owner_id' => $this->user->id])->save();

    $this->actingAs($this->user)
        ->get(route('board'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cars', fn ($cars) => collect($cars)->firstWhere('folderNo', '26-1')['mine'] === true
                && collect($cars)->firstWhere('folderNo', '26-2')['mine'] === false
                && collect($cars)->firstWhere('folderNo', '26-1')['owner']['name'] === $this->user->name));
});
