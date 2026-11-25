<?php

use App\Actions\Inland\InlandRequests;
use App\Models\Car;
use App\Services\Flow\AlarmEngine;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Inland requests with no reply after 24 hours are marked timed out.
Artisan::command('flow:inland-timeouts', function (InlandRequests $inland) {
    $this->info($inland->timeOutOverdue().' inland request(s) timed out.');
})->purpose('Mark inland requests past their reply deadline as timed out');

Schedule::command('flow:inland-timeouts')->everyFifteenMinutes()->withoutOverlapping();

// Closed cars (cancelled, partially or fully completed) are archived once,
// stamped with when they closed; this catches any left unstamped.
Artisan::command('flow:process-archives', function () {
    $stamped = Car::query()
        ->whereIn('lifecycle_status', [Car::LIFECYCLE_CANCELLED, Car::LIFECYCLE_PARTIAL, Car::LIFECYCLE_FULLY])
        ->whereNull('archived_at')
        ->get()
        ->each(fn (Car $car) => $car->forceFill(['archived_at' => $car->cancelled_at ?? $car->updated_at ?? now()])->save())
        ->count();

    $this->info("{$stamped} car(s) archived.");
})->purpose('Stamp the archive date on closed cars that have none');

Schedule::command('flow:process-archives')->everyFifteenMinutes()->withoutOverlapping();

// Alarms (PLAN.md 4.5): every alarm worked out again; each milestone alerts once.
Artisan::command('flow:process-alarms', function () {
    $this->info(AlarmEngine::process().' alert(s) sent.');
})->purpose('Check every alarm and send the alerts that are due');

Schedule::command('flow:process-alarms')->everyFifteenMinutes()->withoutOverlapping();
