<?php

use App\Actions\Inland\InlandRequests;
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
