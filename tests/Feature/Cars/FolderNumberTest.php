<?php

use App\Models\Car;
use App\Support\FolderNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('starts each year at 1', function () {
    expect(FolderNumber::next(Carbon::parse('2026-03-01')))->toBe('26-1');
});

it('follows the highest number of the year, not the newest car', function () {
    Car::factory()->create(['folder_no' => '26-940']);
    Car::factory()->create(['folder_no' => '26-99']);
    Car::factory()->create(['folder_no' => '25-5000']);
    Car::factory()->create(['folder_no' => '26-TEMP']);

    expect(FolderNumber::next(Carbon::parse('2026-11-25')))->toBe('26-941')
        ->and(FolderNumber::next(Carbon::parse('2025-06-01')))->toBe('25-5001')
        ->and(FolderNumber::next(Carbon::parse('2027-01-02')))->toBe('27-1');
});
