<?php

use App\Models\Car;
use App\Models\FinanceStage;
use App\Models\PaymentEvent;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('walks the 40 design cars through their stages once', function () {
    $this->seed([LookupSeeder::class, DemoSeeder::class]);
    $this->seed(DemoSeeder::class);

    expect(User::query()->where('email', 'like', '%@demo.test')->count())->toBe(8)
        ->and(Car::query()->count())->toBe(40)
        ->and(Car::query()->where('lifecycle_status', Car::LIFECYCLE_CANCELLED)->count())->toBe(2)
        ->and(Car::query()->where('lifecycle_status', Car::LIFECYCLE_FULLY)->count())->toBe(3)
        ->and(Car::query()->where('lifecycle_status', Car::LIFECYCLE_PARTIAL)->count())->toBe(2);

    // A car past Forwarder has the earlier stages filled, documents, a
    // payment, comments and its completions on record.
    $shipped = Car::query()->where('folder_no', '26-914')->firstOrFail();
    expect($shipped->forwarder?->vessel_name)->not->toBeNull()
        ->and($shipped->documents()->where('type', 'copy_bl')->exists())->toBeTrue()
        ->and($shipped->completions()->count())->toBeGreaterThan(4)
        ->and($shipped->comments()->count())->toBe(2)
        ->and($shipped->owner_id)->not->toBeNull();

    // Two reversed payments: one open (holds BL Release), one resolved.
    expect(PaymentEvent::query()->where('kind', PaymentEvent::REVERSAL)->distinct()->count('car_id'))->toBe(2)
        ->and(FinanceStage::query()->whereNotNull('reversal_open_at')->count())->toBe(1);
});
