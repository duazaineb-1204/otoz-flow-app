<?php

use App\Models\CarModel;
use App\Models\Country;
use App\Models\Dealer;
use App\Models\InlandCompany;
use App\Models\Make;
use App\Models\Port;
use App\Models\User;
use App\Models\Yard;
use App\Support\Lookups\LookupRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

describe('who can edit lists', function () {
    it('opens every list for admins', function (string $list) {
        $this->actingAs($this->admin)
            ->get(route('lookups.index', $list))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Lists')
                ->where('list', $list)
                ->has('lists', count(LookupRegistry::keys()))
                ->where('auth.can.manageLookups', true));
    })->with(LookupRegistry::keys());

    it('opens the first list from /settings/lists', function () {
        $this->actingAs($this->admin)
            ->get(route('lookups.index'))
            ->assertRedirect(route('lookups.index', 'dealers'));
    });

    it('404s for a list that does not exist', function () {
        $this->actingAs($this->admin)->get('/settings/lists/users')->assertNotFound();
    });

    it('keeps everyone else out', function () {
        $yard = Yard::factory()->create();
        $member = User::factory()->create();

        $this->actingAs($member);

        $this->get(route('lookups.index', 'yards'))->assertForbidden();
        $this->post(route('lookups.store', 'yards'), ['name' => 'Osaka Nanko'])->assertForbidden();
        $this->patch(route('lookups.update', ['list' => 'yards', 'entry' => $yard->id]), [
            'name' => 'Renamed',
        ])->assertForbidden();

        expect(Yard::count())->toBe(1)
            ->and($yard->fresh()->name)->not->toBe('Renamed');
    });

    it('does not let a deactivated admin in', function () {
        $formerAdmin = User::factory()->admin()->deactivated()->create();

        $this->actingAs($formerAdmin)
            ->get(route('lookups.index', 'yards'))
            ->assertRedirect(route('login'));
    });
});

describe('adding and editing', function () {
    it('adds an entry, switched on', function () {
        $this->actingAs($this->admin)
            ->post(route('lookups.store', 'yards'), ['name' => '  Osaka Nanko  '])
            ->assertRedirect(route('lookups.index', 'yards'));

        $yard = Yard::sole();
        expect($yard->name)->toBe('Osaka Nanko')
            ->and($yard->is_active)->toBeTrue();
    });

    it('needs a name, and a new one', function () {
        Yard::factory()->create(['name' => 'Kobe Rokko']);

        $this->actingAs($this->admin)
            ->post(route('lookups.store', 'yards'), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->post(route('lookups.store', 'yards'), ['name' => 'Kobe Rokko'])
            ->assertSessionHasErrors(['name' => 'This name is already in the list.']);

        expect(Yard::count())->toBe(1);
    });

    it('allows the same model name under two makes, not twice under one', function () {
        $toyota = Make::factory()->create(['name' => 'Toyota']);
        $honda = Make::factory()->create(['name' => 'Honda']);
        CarModel::factory()->for($toyota)->create(['name' => 'Fit']);

        $this->actingAs($this->admin)
            ->post(route('lookups.store', 'car_models'), ['make_id' => $honda->id, 'name' => 'Fit'])
            ->assertSessionHasNoErrors();

        $this->post(route('lookups.store', 'car_models'), ['make_id' => $toyota->id, 'name' => 'Fit'])
            ->assertSessionHasErrors('name');

        expect(CarModel::where('name', 'Fit')->count())->toBe(2);
    });

    it('allows the same port name as a load and a destination port', function () {
        Port::factory()->create(['name' => 'Kobe', 'kind' => Port::KIND_LOAD]);

        $this->actingAs($this->admin)
            ->post(route('lookups.store', 'ports'), ['name' => 'Kobe', 'kind' => Port::KIND_DESTINATION])
            ->assertSessionHasNoErrors();

        $this->post(route('lookups.store', 'ports'), ['name' => 'Kobe', 'kind' => Port::KIND_LOAD])
            ->assertSessionHasErrors('name');
    });

    it('checks select fields against their choices', function (string $list, array $input, string $field) {
        $this->actingAs($this->admin)
            ->post(route('lookups.store', $list), ['name' => 'Something', ...$input])
            ->assertSessionHasErrors($field);
    })->with([
        'unknown country' => ['dealers', ['country_id' => 999999], 'country_id'],
        'unknown port kind' => ['ports', ['kind' => 'airport'], 'kind'],
        'unknown channel' => ['inland_companies', ['channel' => 'fax'], 'channel'],
        'model without make' => ['car_models', [], 'make_id'],
        'bad email' => ['dealers', ['email' => 'not-an-email'], 'email'],
    ]);

    it('saves optional fields, and blanks them as empty', function () {
        $pakistan = Country::factory()->create(['name' => 'Pakistan']);

        $this->actingAs($this->admin)->post(route('lookups.store', 'dealers'), [
            'name' => 'Rehan Motors',
            'country_id' => $pakistan->id,
            'email' => 'sales@rehan.example',
            'phone' => '   ',
        ]);

        $dealer = Dealer::sole();
        expect($dealer->country_id)->toBe($pakistan->id)
            ->and($dealer->email)->toBe('sales@rehan.example')
            ->and($dealer->phone)->toBeNull();
    });

    it('edits an entry and switches it off without deleting it', function () {
        $company = InlandCompany::factory()->create(['name' => 'FWT', 'channel' => 'both']);

        $this->actingAs($this->admin)
            ->patch(route('lookups.update', ['list' => 'inland_companies', 'entry' => $company->id]), [
                'name' => 'FWT Logistics',
                'channel' => 'email',
                'is_active' => '0',
            ])
            ->assertSessionHasNoErrors();

        $company->refresh();
        expect($company->name)->toBe('FWT Logistics')
            ->and($company->channel)->toBe('email')
            ->and($company->is_active)->toBeFalse();
    });

    it('lets an entry keep its own name when edited', function () {
        $yard = Yard::factory()->create(['name' => 'Kobe Rokko']);

        $this->actingAs($this->admin)
            ->patch(route('lookups.update', ['list' => 'yards', 'entry' => $yard->id]), ['name' => 'Kobe Rokko'])
            ->assertSessionHasNoErrors();
    });

    it('marks switched-off countries in the choices, and lists active entries first', function () {
        Country::factory()->create(['name' => 'Aland', 'is_active' => false]);
        Country::factory()->create(['name' => 'Kenya']);
        Dealer::factory()->create(['name' => 'Zeta', 'is_active' => true]);
        Dealer::factory()->inactive()->create(['name' => 'Alpha']);

        $this->actingAs($this->admin)
            ->get(route('lookups.index', 'dealers'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries.0.name', 'Zeta')
                ->where('entries.1.name', 'Alpha')
                ->where('options.country_id', [
                    ['value' => Country::where('name', 'Kenya')->value('id'), 'label' => 'Kenya', 'active' => true],
                    ['value' => Country::where('name', 'Aland')->value('id'), 'label' => 'Aland', 'active' => false],
                ]));
    });
});
