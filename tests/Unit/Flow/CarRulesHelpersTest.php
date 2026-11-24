<?php

use App\Models\Country;
use App\Services\Flow\InspectionRule;
use App\Support\ChassisNo;

it('normalizes chassis numbers', function (?string $input, ?string $expected) {
    expect(ChassisNo::normalize($input))->toBe($expected);
})->with([
    ['NHP10-1234567', 'NHP10-1234567'],
    [' nhp10 - 1234567 ', 'NHP10-1234567'],
    ["zvw30\t76543", 'ZVW3076543'],
    ['   ', null],
    [null, null],
]);

it('decides inspection from the country, or the override', function (?bool $countryNeeds, bool $override, string $expected) {
    $country = $countryNeeds === null ? null : new Country(['inspection_required' => $countryNeeds]);

    expect(InspectionRule::for($country, $override))->toBe($expected);
})->with([
    'country needs it' => [true, false, 'yes'],
    'country does not' => [false, false, 'no'],
    'unknown country' => [null, false, 'no'],
    'client asked' => [false, true, 'yes'],
]);
