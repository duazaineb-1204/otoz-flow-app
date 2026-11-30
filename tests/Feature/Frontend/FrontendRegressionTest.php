<?php

use Illuminate\Support\Facades\Process;

/*
 * Node regression scripts in tests/js. Each prints "<name>: ok" when it
 * passes; a new script needs a line in the dataset below, or it never runs.
 */
it('passes the frontend regression script', function (string $script) {
    $result = Process::path(base_path())->run([
        'node',
        '--experimental-strip-types',
        '--no-warnings',
        "tests/js/{$script}.mjs",
    ]);

    expect($result->errorOutput())->toBe('')
        ->and($result->successful())->toBeTrue()
        ->and($result->output())->toContain("{$script}: ok");
})->with([
    'localeParityRegression',
    'toastRegression',
    'addCarSectionsRegression',
    'boardRegression',
    'carDrawerRegression',
    'stageWorkRegression',
    'activityRegression',
    'inlandRegression',
    'certificateExpiryRegression',
    'inspectionRegression',
    'dispatchRegression',
    'closingRegression',
    'documentsRegression',
    'chatRegression',
    'tasksRegression',
    'alertsRegression',
    'alertCountsRegression',
    'analyticsRegression',
]);
