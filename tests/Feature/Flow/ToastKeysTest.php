<?php

use Illuminate\Support\Facades\File;

/*
 * Every toast the server flashes ({key, params}) has its text in both
 * languages; otherwise the raw key shows on screen.
 */

/** @return list<string> */
function flashedToastKeys(): array
{
    $keys = [];

    foreach (File::files(app_path('Http/Controllers')) as $file) {
        preg_match_all("/'key' => '([a-zA-Z_.]+)'/", $file->getContents(), $matches);
        $keys = [...$keys, ...$matches[1]];
    }

    // Keys built from a value: every value they can take.
    return [
        ...$keys,
        'inspection.toast.repair', 'inspection.toast.re_auction',
        'inspection.toast.reinspection_pass', 'inspection.toast.reinspection_failed',
    ];
}

it('has text for every toast key in both languages', function (string $locale) {
    $messages = json_decode(File::get(resource_path("js/locales/{$locale}.json")), true);

    $missing = array_values(array_filter(
        array_unique(flashedToastKeys()),
        fn (string $key) => ! is_string(data_get($messages, $key)),
    ));

    expect(flashedToastKeys())->not->toBeEmpty()
        ->and($missing)->toBe([]);
})->with(['en', 'ja']);
