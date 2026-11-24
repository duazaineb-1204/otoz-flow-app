<?php

namespace App\Services\Flow;

use App\Models\Country;

/**
 * Whether a car needs a pre-export inspection (Car Sale "inspection
 * required"). It comes from the destination country (countries list,
 * editable by admins), or the "client requested inspection" override.
 * Unknown destination: no. Applied again whenever either changes.
 */
final class InspectionRule
{
    public static function for(?Country $destination, bool $override = false): string
    {
        return $override || ($destination?->inspection_required ?? false)
            ? StageRules::YES
            : StageRules::NO;
    }
}
