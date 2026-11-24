<?php

namespace App\Support;

/**
 * Chassis numbers are compared and stored one way: upper-case, no spaces.
 * "nhp10 - 1234567" and "NHP10-1234567" are the same car.
 */
final class ChassisNo
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtoupper(preg_replace('/\s+/', '', $value) ?? '');

        return $normalized === '' ? null : $normalized;
    }
}
