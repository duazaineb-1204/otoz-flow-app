<?php

namespace App\Support;

use App\Models\Car;
use Carbon\CarbonInterface;

/**
 * Folder numbers read "YY-N": the year's last two digits and a running
 * number (26-931). Add Car suggests the next free one; people may type
 * another, as long as it is unique.
 */
final class FolderNumber
{
    public static function next(?CarbonInterface $today = null): string
    {
        $prefix = ($today ?? now())->format('y').'-';

        $highest = Car::query()
            ->where('folder_no', 'like', $prefix.'%')
            ->pluck('folder_no')
            ->map(fn (string $folder) => substr($folder, strlen($prefix)))
            ->filter(fn (string $number) => ctype_digit($number))
            ->map(fn (string $number) => (int) $number)
            ->max() ?? 0;

        return $prefix.($highest + 1);
    }
}
