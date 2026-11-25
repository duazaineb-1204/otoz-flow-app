<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Certificate expiry (PLAN.md 4.5; reference CertificateExpiryService):
 * days left counted in Japan calendar days, and how urgent that is.
 * Reminders go out 7, 5, 3, 2 and 1 days before (alarms, step 21).
 *
 * The Export Certificate's date is export_cert.ec_expiry_date; the
 * Inspection Certificate's comes with Insp & Ship.
 */
final class CertificateExpiry
{
    public const NORMAL = 'normal';

    public const WARNING = 'warning';

    public const EXPIRED = 'expired';

    /**
     * Days from today (Japan) to the expiry date: 0 on the day it expires,
     * negative once past. Null without a date.
     */
    public static function daysLeft(DateTimeInterface|string|null $expiry, ?DateTimeInterface $now = null): ?int
    {
        if ($expiry === null || $expiry === '') {
            return null;
        }

        $zone = config('flow.timezone');
        $today = Carbon::instance($now ?? now())->setTimezone($zone)->startOfDay();
        $date = Carbon::parse(
            $expiry instanceof DateTimeInterface ? $expiry->format('Y-m-d') : $expiry,
            $zone,
        )->startOfDay();

        return (int) $today->diffInDays($date, false);
    }

    /** normal, warning (within the first reminder), or expired (past the date). */
    public static function status(int $daysLeft): string
    {
        return match (true) {
            $daysLeft < 0 => self::EXPIRED,
            $daysLeft <= max(self::reminderDays()) => self::WARNING,
            default => self::NORMAL,
        };
    }

    /**
     * Days before expiry when reminders go out, largest first.
     *
     * @return list<int>
     */
    public static function reminderDays(): array
    {
        $days = array_values(array_unique(array_filter(
            array_map('intval', (array) config('flow.certificate_expiry.reminder_days', [7, 5, 3, 2, 1])),
            fn (int $day) => $day > 0,
        )));
        rsort($days);

        return $days === [] ? [7, 5, 3, 2, 1] : $days;
    }

    /**
     * What the screens show, or null without a date.
     *
     * @return array{date: string, daysLeft: int, status: string, reminders: list<int>}|null
     */
    public static function summary(DateTimeInterface|string|null $expiry): ?array
    {
        $days = self::daysLeft($expiry);

        if ($days === null) {
            return null;
        }

        return [
            'date' => $expiry instanceof DateTimeInterface ? $expiry->format('Y-m-d') : (string) $expiry,
            'daysLeft' => $days,
            'status' => self::status($days),
            'reminders' => self::reminderDays(),
        ];
    }
}
