<?php

use App\Services\Flow\CarState;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;

/*
 * Every key the stage rules can produce has a label in both languages, so
 * the Board's "Next:" line and the stage screens never show a raw key.
 */

function locale(string $name): array
{
    return json_decode(file_get_contents(resource_path("js/locales/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
}

/** Snapshots that walk every branch of the rules. */
function branchStates(): array
{
    $yes = ['car_sale' => ['inspection_required' => 'yes', 'accessories_required' => 'yes']];
    $failed = fn (array $extra) => CarState::make(['stages' => [
        ...$yes,
        'insp_ship' => ['apply_inspection' => true, 'inspection_result' => 'failed', 'repair_decision' => 'repair', ...$extra],
        'bl_release' => ['bl_dispatch_method' => 'courier'],
        'accessories' => ['acc_required' => true],
    ], 'inland' => ['party_mode' => 'separate_parties']]);

    return [
        CarState::make(['stages' => $yes]),
        $failed([]),
        $failed(['re_inspection_customer_approval' => 'no']),
        $failed(['re_inspection_customer_approval' => 'yes', 're_inspection_result' => 'pass']),
        CarState::make(['stages' => [...$yes, 'insp_ship' => ['apply_inspection' => true]]]),
    ];
}

it('labels every requirement and expected document in English and Japanese', function (string $lang) {
    $labels = locale($lang);
    $keys = [];

    foreach (branchStates() as $state) {
        $rules = StageRules::for($state);

        foreach (StageCatalog::keys() as $stage) {
            $keys = [...$keys, ...array_keys($rules->requirements($stage)), ...$rules->missingDocuments($stage)];
        }
    }

    $missing = [];

    foreach (array_unique($keys) as $key) {
        [$scope, $field] = explode('.', $key, 2);
        $label = $scope === 'doc' ? ($labels['docs'][$field] ?? null) : ($labels['req'][$scope][$field] ?? null);

        if (! is_string($label) || $label === '') {
            $missing[] = $key;
        }
    }

    expect($missing)->toBe([])
        ->and(count(array_unique($keys)))->toBeGreaterThan(60);
})->with(['en', 'ja']);

it('labels every stage, blocker and document type', function (string $lang) {
    $labels = locale($lang);
    $blockers = array_values(array_filter(
        (new ReflectionClass(StageRules::class))->getConstants(),
        fn ($value, $name) => str_starts_with($name, 'BLOCK_'),
        ARRAY_FILTER_USE_BOTH,
    ));

    expect(array_diff(StageCatalog::keys(), array_keys($labels['stages'])))->toBe([])
        ->and(array_values(array_diff($blockers, array_keys($labels['blockers']))))->toBe([])
        ->and(array_values(array_diff(array_keys(config('flow.document_types')), array_keys($labels['docs']))))->toBe([]);
})->with(['en', 'ja']);
