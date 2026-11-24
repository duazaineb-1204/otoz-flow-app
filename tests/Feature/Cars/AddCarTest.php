<?php

use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\Country;
use App\Models\Dealer;
use App\Models\Make;
use App\Models\Port;
use App\Models\User;
use App\Models\Yard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->toyota = Make::factory()->create(['name' => 'Toyota']);
    $this->pakistan = Country::factory()->create(['name' => 'Pakistan', 'inspection_required' => true]);
    $this->uk = Country::factory()->create(['name' => 'United Kingdom', 'inspection_required' => false]);
});

/** The required fields of Add Car, plus any overrides. */
function essentials(array $overrides = []): array
{
    return [
        'folder_no' => '26-931',
        'reference_no' => 'REF-5201',
        'purchase_date' => now()->subDays(2)->toDateString(),
        'make_id' => test()->toyota->id,
        'chassis_no' => 'NHP10-1234567',
        'purchase_price' => 850000,
        'purchase_currency' => 'JPY',
        ...$overrides,
    ];
}

function addCar(array $overrides = [])
{
    return test()->actingAs(test()->user)
        ->from(route('dashboard'))
        ->post(route('cars.store'), essentials($overrides));
}

describe('adding a car', function () {
    it('creates the car in Car Sale and says so', function () {
        addCar()
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('toast', ['key' => 'addCar.added', 'params' => ['folder' => '26-931']]);

        $car = Car::sole();
        expect($car->folder_no)->toBe('26-931')
            ->and($car->current_stage)->toBe(0)
            ->and($car->lifecycle_status)->toBe('active')
            ->and($car->stage_entered_at)->not->toBeNull()
            ->and($car->created_by)->toBe($this->user->id)
            ->and($car->purchase_price)->toBe('850000.00')
            ->and($car->purchase_currency)->toBe('JPY');
    });

    it('pre-fills Car Sale as the reference does', function () {
        addCar();

        $sale = Car::sole()->carSale;
        expect($sale->car_purchased)->toBeTrue()
            ->and($sale->import_rule)->toBe('pending')
            ->and($sale->accessories_required)->toBe('no')
            ->and($sale->inspection_required)->toBe('no')
            ->and($sale->customer_approval)->toBeFalse();
    });

    it('keeps a chosen import rule', function () {
        addCar(['import_rule' => 'verified']);

        expect(Car::sole()->carSale->import_rule)->toBe('verified');
    });

    it('takes inspection from the destination country, or the override', function (string $country, bool $override, string $expected) {
        addCar([
            'destination_country_id' => $this->{$country}->id,
            'inspection_override' => $override,
        ]);

        expect(Car::sole()->carSale->inspection_required)->toBe($expected)
            ->and(Car::sole()->inspection_override)->toBe($override);
    })->with([
        'Pakistan' => ['pakistan', false, 'yes'],
        'United Kingdom' => ['uk', false, 'no'],
        'United Kingdom, client asked' => ['uk', true, 'yes'],
    ]);

    it('turns on the Accessories stage when accessories are ticked', function () {
        addCar(['accessories' => ['sun_roof', 'alloy_wheels']]);

        $car = Car::sole();
        expect($car->carSale->accessories_required)->toBe('yes')
            ->and($car->accessories->pluck('accessory')->sort()->values()->all())->toBe(['alloy_wheels', 'sun_roof']);
    });

    it('fills the destination port when the country has only one', function () {
        $karachi = Port::factory()->create(['name' => 'Karachi', 'country_id' => $this->pakistan->id]);
        Port::factory()->create(['name' => 'Southampton', 'country_id' => $this->uk->id]);
        Port::factory()->create(['name' => 'Felixstowe', 'country_id' => $this->uk->id]);

        addCar(['destination_country_id' => $this->pakistan->id]);
        expect(Car::sole()->destination_port_id)->toBe($karachi->id);

        addCar(['folder_no' => '26-932', 'chassis_no' => 'ZVW30-7654321', 'destination_country_id' => $this->uk->id]);
        expect(Car::where('folder_no', '26-932')->value('destination_port_id'))->toBeNull();
    });

    it('saves the optional sections', function () {
        $model = CarModel::factory()->for($this->toyota)->create(['name' => 'Aqua']);
        $site = AuctionSite::factory()->create();
        $dealer = Dealer::factory()->create();
        $yard = Yard::factory()->create();
        $kobe = Port::factory()->create(['name' => 'Kobe', 'kind' => Port::KIND_LOAD]);

        addCar([
            'car_model_id' => $model->id, 'purchase_source' => 'auction_site', 'auction_site_id' => $site->id,
            'lot_no' => '40211', 'dealer_id' => $dealer->id, 'registration_year' => 2019, 'manufacture_month' => 4,
            'mileage_km' => 42000, 'model_code' => 'NHP10', 'engine_cc' => 1500, 'fuel_type' => 'hybrid',
            'transmission' => 'automatic', 'steering' => 'right', 'drive' => '2wd', 'exterior_colour' => 'Pearl',
            'doors' => 5, 'seats' => 5, 'yard_id' => $yard->id, 'load_port_id' => $kobe->id, 'has_shaken' => true,
            'sale_price' => 1200000,
        ])->assertSessionHasNoErrors();

        $car = Car::sole();
        expect($car->carModel->name)->toBe('Aqua')
            ->and($car->fuel_type)->toBe('hybrid')
            ->and($car->load_port_id)->toBe($kobe->id)
            ->and($car->has_shaken)->toBeTrue()
            ->and($car->sale_price)->toBe('1200000.00')
            ->and($car->sale_currency)->toBe('JPY');
    });

    it('stores the chassis number in capitals without spaces', function () {
        addCar(['chassis_no' => ' nhp10 - 1234567 ']);

        expect(Car::sole()->chassis_no)->toBe('NHP10-1234567');
    });
});

describe('what Add Car refuses', function () {
    it('needs the essentials', function () {
        $this->actingAs($this->user)
            ->post(route('cars.store'), [])
            ->assertSessionHasErrors(['folder_no', 'reference_no', 'purchase_date', 'chassis_no', 'purchase_price'])
            ->assertSessionHasErrors(['make_id' => 'The make field is required.']);

        expect(Car::count())->toBe(0);
    });

    it('refuses a folder number or chassis already used, whatever the spacing or case', function () {
        addCar();

        addCar(['chassis_no' => 'ZZZ-1'])->assertSessionHasErrors(['folder_no' => 'Another car already has this folder number.']);
        addCar(['folder_no' => '26-999', 'chassis_no' => 'nhp10-1234567 '])
            ->assertSessionHasErrors(['chassis_no' => 'Another car already has this chassis number.']);

        expect(Car::count())->toBe(1);
    });

    it('refuses a model of another make', function () {
        $honda = Make::factory()->create(['name' => 'Honda']);
        $fit = CarModel::factory()->for($honda)->create(['name' => 'Fit']);

        addCar(['car_model_id' => $fit->id])->assertSessionHasErrors('car_model_id');
    });

    it('refuses switched-off list entries', function () {
        $old = Make::factory()->inactive()->create();

        addCar(['make_id' => $old->id])->assertSessionHasErrors('make_id');
    });

    it('takes only a port of loading as the port of loading', function () {
        $karachi = Port::factory()->create(['kind' => Port::KIND_DESTINATION]);

        addCar(['load_port_id' => $karachi->id])->assertSessionHasErrors('load_port_id');
    });

    it('refuses a future purchase date', function () {
        addCar(['purchase_date' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors(['purchase_date' => 'The purchase date cannot be in the future.']);
    });

    it('keeps yen whole', function () {
        addCar(['purchase_price' => 850000.5])->assertSessionHasErrors(['purchase_price' => 'Yen amounts are whole numbers.']);
        addCar(['purchase_price' => 1200.5, 'purchase_currency' => 'USD'])->assertSessionHasNoErrors();
    });

    it('needs a sale price above the purchase price in the same currency only', function () {
        addCar(['sale_price' => 850000])
            ->assertSessionHasErrors(['sale_price' => 'The sale price must be above the purchase price.']);

        addCar(['sale_price' => 9000, 'sale_currency' => 'USD'])->assertSessionHasNoErrors();
        expect(Car::sole()->sale_currency)->toBe('USD');
    });

    it('refuses unknown choices', function (string $field, mixed $value) {
        addCar([$field => $value])->assertSessionHasErrors(str_starts_with($field, 'accessories') ? 'accessories.0' : $field);
    })->with([
        ['purchase_currency', 'PKR'],
        ['fuel_type', 'steam'],
        ['purchase_source', 'friend'],
        ['import_rule', 'maybe'],
        ['manufacture_month', 13],
        ['accessories', ['jet_pack']],
    ]);

    it('requires signing in', function () {
        $this->post(route('cars.store'), essentials())->assertRedirect(route('login'));
        expect(Car::count())->toBe(0);
    });
});

describe('the Add Car form', function () {
    it('offers the next folder number and the active list entries', function () {
        CarModel::factory()->for($this->toyota)->create(['name' => 'Aqua', 'model_code' => 'NHP10']);
        Make::factory()->inactive()->create(['name' => 'Gone']);
        Port::factory()->create(['name' => 'Kobe', 'kind' => Port::KIND_LOAD]);
        Port::factory()->create(['name' => 'Karachi', 'kind' => Port::KIND_DESTINATION]);
        Car::factory()->for($this->toyota)->create(['folder_no' => now()->format('y').'-930']);

        $this->actingAs($this->user)
            ->getJson(route('cars.create'))
            ->assertOk()
            ->assertJsonPath('nextFolderNo', now()->format('y').'-931')
            ->assertJsonPath('makes', [['value' => $this->toyota->id, 'label' => 'Toyota']])
            ->assertJsonPath('models.0.model_code', 'NHP10')
            ->assertJsonPath('loadPorts.0.label', 'Kobe')
            ->assertJsonCount(1, 'loadPorts')
            ->assertJsonPath('countries.0.inspection_required', true)
            ->assertJsonPath('currencies', ['JPY', 'USD', 'EUR', 'GBP'])
            ->assertJsonCount(25, 'accessories');
    });

    it('requires signing in', function () {
        $this->getJson(route('cars.create'))->assertUnauthorized();
    });

    it('turns the saved flash into a toast prop', function () {
        $this->actingAs($this->user)
            ->withSession(['toast' => ['key' => 'addCar.added', 'params' => ['folder' => '26-1']]])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('flash.toast.params.folder', '26-1'));
    });
});
