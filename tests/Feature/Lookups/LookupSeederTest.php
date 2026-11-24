<?php

use App\Models\AuctionSite;
use App\Models\CarModel;
use App\Models\Country;
use App\Models\Dealer;
use App\Models\InlandCompany;
use App\Models\InspectionCompany;
use App\Models\Port;
use App\Models\Yard;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(LookupSeeder::class));

it('seeds the country list, with the inspection countries from the reference', function () {
    expect(Country::count())->toBe(count(require database_path('data/countries.php')))
        ->and(Country::where('inspection_required', true)->orderBy('name')->pluck('name')->all())
        ->toBe(['Jamaica', 'Kenya', 'Pakistan', 'Saint Kitts and Nevis']);
});

it('seeds load ports in Japan and destination ports with their country', function () {
    expect(Port::where('kind', Port::KIND_LOAD)->orderBy('name')->pluck('name')->all())
        ->toBe(['Kobe', 'Nagoya', 'Osaka', 'Yokohama'])
        ->and(Port::where('kind', Port::KIND_LOAD)->first()->country->name)->toBe('Japan')
        ->and(Port::where('name', 'Karachi')->first()->country->name)->toBe('Pakistan');
});

it('seeds inspection companies with the country each covers', function () {
    expect(InspectionCompany::with('country')->get()->mapWithKeys(fn ($c) => [$c->name => $c->country->name])->all())
        ->toEqual([
            'EAA' => 'Saint Kitts and Nevis',
            'QISJ' => 'Kenya',
            'ATJ' => 'Jamaica',
            'JEVIC' => 'Pakistan',
        ]);
});

it('seeds the reference companies, sites, yards and models', function () {
    expect(InlandCompany::count())->toBe(7)
        ->and(AuctionSite::pluck('name')->sort()->values()->all())->toBe(['As Net', 'USS', 'iAuc'])
        ->and(Yard::count())->toBe(3)
        ->and(CarModel::whereHas('make', fn ($q) => $q->where('name', 'Toyota'))->count())->toBe(6);
});

it('seeds no dealers: they are real customers an admin adds', function () {
    expect(Dealer::count())->toBe(0);
});

it('can run again without duplicating or undoing admin edits', function () {
    Yard::where('name', 'Kobe Rokko')->update(['is_active' => false]);
    Country::where('name', 'Kenya')->update(['inspection_required' => false]);
    $counts = [Country::count(), Port::count(), CarModel::count(), Yard::count()];

    $this->seed(LookupSeeder::class);

    expect([Country::count(), Port::count(), CarModel::count(), Yard::count()])->toBe($counts)
        ->and(Yard::where('name', 'Kobe Rokko')->value('is_active'))->toBeFalse()
        ->and(Country::where('name', 'Kenya')->value('inspection_required'))->toBeFalse();
});
