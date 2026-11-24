<?php

/*
 * config/flow.php holds rule constants later steps depend on. These guard
 * the values PLAN.md fixes, so a typo shows up here, not in a car's stage.
 */

$config = fn () => require dirname(__DIR__, 2).'/config/flow.php';

it('offers exactly JPY, USD, EUR and GBP, with JPY in whole yen', function () use ($config) {
    $flow = $config();

    expect(array_keys($flow['currencies']))->toBe(['JPY', 'USD', 'EUR', 'GBP'])
        ->and($flow['default_currency'])->toBe('JPY')
        ->and($flow['currencies']['JPY']['decimals'])->toBe(0);
});

it('allows cancelling only from Car Sale to Forwarder', function () use ($config) {
    expect($config()['cancellable_stages'])->toBe([0, 1, 2, 3, 4]);
});

it('marks exactly EC, AD and ED as important documents', function () use ($config) {
    $important = array_keys(array_filter($config()['document_types'], fn ($type) => $type['important']));

    expect($important)->toEqualCanonicalizing(['export_certificate', 'auction_document', 'ed_document']);
});

it('keeps every Copy BL version and allows several yard photos', function () use ($config) {
    $types = $config()['document_types'];

    expect($types['copy_bl']['versions'] ?? false)->toBeTrue()
        ->and($types['yard_pictures']['multiple'] ?? false)->toBeTrue();
});

it('lists Japan holidays as unique, sorted, real dates', function () use ($config) {
    $holidays = $config()['japan_holidays'];
    $sorted = $holidays;
    sort($sorted);

    expect($holidays)->toBe($sorted)
        ->and(array_unique($holidays))->toHaveCount(count($holidays));

    foreach ($holidays as $date) {
        expect(DateTime::createFromFormat('!Y-m-d', $date)?->format('Y-m-d'))->toBe($date);
    }
});

it('leaves svg out of uploads', function () use ($config) {
    expect($config()['upload_mimes'])->not->toContain('svg')
        ->and($config()['upload_max_kilobytes'])->toBe(30720);
});
