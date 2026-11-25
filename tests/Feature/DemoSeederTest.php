<?php

use App\Models\Car;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds the design team and 40 sample cars once', function () {
    $this->seed([LookupSeeder::class, DemoSeeder::class]);
    $this->seed(DemoSeeder::class);

    expect(User::query()->where('email', 'like', '%@demo.test')->count())->toBe(8)
        ->and(Car::query()->count())->toBe(40)
        ->and(Car::query()->where('lifecycle_status', Car::LIFECYCLE_CANCELLED)->count())->toBe(2)
        ->and(Car::query()->where('current_stage', 9)->count())->toBeGreaterThan(5);
});
