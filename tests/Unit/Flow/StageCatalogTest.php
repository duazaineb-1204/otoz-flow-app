<?php

use App\Support\Stage;
use App\Support\StageCatalog as S;

it('has the 11 steps in path order', function () {
    expect(S::keys())->toBe([
        'car_sale', 'data_entry', 'inland', 'export_cert', 'insp_ship', 'forwarder',
        'finance', 'bl_release', 'docs_dispatch', 'accessories', 'completed',
    ]);
});

it('numbers stages 0–9 as current_stage, with Inland outside the numbering', function () {
    $numbers = array_map(fn (Stage $stage) => $stage->number, S::all());

    expect(array_values($numbers))->toBe([0, 1, null, 2, 3, 4, 5, 6, 7, 8, 9])
        ->and(S::forNumber(6)->label)->toBe('BL Release')
        ->and(S::forNumber(9)->key)->toBe('completed');
});

it('gives each step its path position, which picks its colour', function () {
    expect(array_values(array_map(fn (Stage $stage) => $stage->position, S::all())))
        ->toBe(range(0, 10));
});

it('makes exactly Insp & Ship, Docs Dispatch and Accessories conditional', function () {
    $conditional = array_keys(array_filter(S::all(), fn (Stage $stage) => $stage->isConditional()));

    expect($conditional)->toBe(['insp_ship', 'docs_dispatch', 'accessories']);
});

it('runs Inland alongside, as a board column', function () {
    expect(S::get('inland')->alongside)->toBeTrue()
        ->and(S::get('inland')->number)->toBeNull()
        ->and(array_filter(S::all(), fn (Stage $stage) => $stage->alongside))->toHaveCount(1);
});

it('has the design targets and teams', function () {
    expect(S::get('export_cert')->teams)->toBe(['JP', 'PK'])
        ->and(S::get('export_cert')->targetWorkingDays)->toBe(10)
        ->and(S::get('bl_release')->targetWorkingDays)->toBe(3)
        ->and(S::get('finance')->teams)->toBe(['PK']);
});

it('refuses unknown stages', function () {
    S::get('customs');
})->throws(InvalidArgumentException::class);

it('refuses unknown numbers', function () {
    S::forNumber(10);
})->throws(InvalidArgumentException::class);

it('exports every stage for the frontend', function () {
    $stages = S::toArray();

    expect($stages)->toHaveCount(11)
        ->and($stages[2])->toBe([
            'key' => 'inland',
            'number' => null,
            'position' => 2,
            'label' => 'Inland',
            'plain' => 'Move to yard',
            'teams' => ['JP'],
            'target' => 5,
            'condition' => null,
            'alongside' => true,
        ]);
});
