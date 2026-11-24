<?php

use App\Support\WorkingDays;
use Illuminate\Support\Carbon;

// November 2026: Mon 2, ..., Fri 20, Sat 21, Sun 22, Mon 23 (Labour Thanksgiving, a holiday), Tue 24.

it('counts 0 on the day a car enters a stage', function () {
    expect(WorkingDays::between(Carbon::parse('2026-11-18 09:00', 'Asia/Tokyo'), Carbon::parse('2026-11-18 18:00', 'Asia/Tokyo')))->toBe(0);
});

it('counts weekdays after the start, up to and including the end', function () {
    expect(WorkingDays::between(Carbon::parse('2026-11-16'), Carbon::parse('2026-11-20')))->toBe(4);
});

it('skips weekends and Japan holidays', function () {
    // Fri 20 → Tue 24: Sat, Sun and the Mon 23 holiday don't count.
    expect(WorkingDays::between(Carbon::parse('2026-11-20'), Carbon::parse('2026-11-24')))->toBe(1)
        ->and(WorkingDays::isWorkingDay(Carbon::parse('2026-11-23')))->toBeFalse()
        ->and(WorkingDays::isWorkingDay(Carbon::parse('2026-11-21')))->toBeFalse()
        ->and(WorkingDays::isWorkingDay(Carbon::parse('2026-11-24')))->toBeTrue();
});

it('counts in Japan time', function () {
    // 16:00 UTC on Thursday is already Friday 01:00 in Tokyo.
    expect(WorkingDays::between(Carbon::parse('2026-11-18 10:00', 'UTC'), Carbon::parse('2026-11-19 16:00', 'UTC')))->toBe(2);
});

it('gives 0 when the end is before the start', function () {
    expect(WorkingDays::between(Carbon::parse('2026-11-20'), Carbon::parse('2026-11-10')))->toBe(0);
});

it('adds working days for deadlines', function () {
    expect(WorkingDays::add(Carbon::parse('2026-11-19'), 3)->toDateString())->toBe('2026-11-25')
        ->and(WorkingDays::add(Carbon::parse('2026-11-19'), 0)->toDateString())->toBe('2026-11-19');
});
