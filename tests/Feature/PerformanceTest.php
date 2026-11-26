<?php

use App\Models\Car;
use App\Models\Dealer;
use App\Models\User;
use App\Support\StageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// N+1 guard (DECISIONS.md D4): a page must not run more queries because
// there are more cars.

function carsWithData(int $count): void
{
    $stages = [StageCatalog::CAR_SALE, StageCatalog::EXPORT_CERT, StageCatalog::FORWARDER, StageCatalog::FINANCE, StageCatalog::BL_RELEASE];

    foreach (range(1, $count) as $i) {
        $car = Car::factory()->create(['dealer_id' => Dealer::factory()->create()->id]);
        $car->forceFill([
            'current_stage' => StageCatalog::get($stages[$i % count($stages)])->number,
            'stage_entered_at' => now()->subDays($i),
        ])->save();
        $car->finance()->create([])->forceFill(['payment_status' => 'partially_paid', 'payment_percentage' => 40])->save();
        $car->forwarder()->create([])->forceFill(['vessel_name' => 'Morning Celine', 'etd' => now()->addDays(3)])->save();
    }
}

function queriesFor(User $user, string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->actingAs($user)->get($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('runs the same number of queries for 3 or 15 cars', function (string $route) {
    $user = User::factory()->create();

    carsWithData(3);
    $few = queriesFor($user, route($route));

    carsWithData(12);
    $many = queriesFor($user, route($route));

    expect($many)->toBeLessThanOrEqual($few, "{$route}: {$few} queries with 3 cars, {$many} with 15");
})->with(['dashboard', 'board', 'cars.index', 'finance.chase', 'analytics', 'shipments', 'outcomes']);

it('opens the car drawer with the same number of queries whatever the history size', function () {
    $user = User::factory()->create();
    carsWithData(1);
    $car = Car::query()->firstOrFail();

    $history = function (int $from, int $to) use ($car, $user) {
        foreach (range($from, $to) as $n) {
            $car->comments()->create(['user_id' => $user->id, 'body' => "Note {$n}"]);
            $car->activityLogs()->create(['user_id' => $user->id, 'type' => 'comment']);
            $car->paymentEvents()->create(['kind' => 'payment', 'reason' => "Line {$n}", 'user_id' => $user->id, 'occurred_at' => now()]);
        }
    };

    // Two lines of each kind first (so every eager load already runs), then ten.
    $history(1, 2);
    $few = queriesFor($user, route('cars.index', ['car' => $car->id]));
    $history(3, 10);

    expect(queriesFor($user, route('cars.index', ['car' => $car->id])))->toBeLessThanOrEqual($few);
});
