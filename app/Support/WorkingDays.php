<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Japan working days: weekends and the holidays in config flow.japan_holidays
 * don't count. Dates are taken in Japan time (config flow.timezone), since
 * stage targets are Japan office days.
 */
final class WorkingDays
{
    /**
     * Working days after `$from` up to and including `$to`: 0 on the day a
     * car enters a stage, 1 the next working day, and so on.
     */
    public static function between(DateTimeInterface $from, DateTimeInterface $to): int
    {
        $day = self::date($from);
        $end = self::date($to);
        $count = 0;

        while ($day < $end) {
            $day = $day->addDay();

            if (self::isWorkingDay($day)) {
                $count++;
            }
        }

        return $count;
    }

    public static function isWorkingDay(DateTimeInterface $date): bool
    {
        $day = self::date($date);

        return ! $day->isWeekend()
            && ! in_array($day->toDateString(), config('flow.japan_holidays', []), true);
    }

    /**
     * The date `$days` working days after `$from` (for deadlines).
     */
    public static function add(DateTimeInterface $from, int $days): CarbonImmutable
    {
        $day = self::date($from);

        while ($days > 0) {
            $day = $day->addDay();

            if (self::isWorkingDay($day)) {
                $days--;
            }
        }

        return $day;
    }

    private static function date(DateTimeInterface $value): CarbonImmutable
    {
        return CarbonImmutable::instance($value)
            ->setTimezone(config('flow.timezone', 'Asia/Tokyo'))
            ->startOfDay();
    }
}
