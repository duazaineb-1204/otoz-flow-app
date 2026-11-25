<?php

use App\Actions\Cars\CreateCar;
use App\Actions\Cars\UpdateCarIdentity;
use App\Models\Car;
use App\Models\Country;
use App\Models\Make;
use App\Models\Port;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->toyota = Make::factory()->create(['name' => 'Toyota']);
    $this->pakistan = Country::factory()->create(['name' => 'Pakistan', 'inspection_required' => true]);
    $this->uk = Country::factory()->create(['name' => 'United Kingdom']);
    $this->karachi = Port::factory()->create(['name' => 'Karachi', 'country_id' => $this->pakistan->id]);
    $this->southampton = Port::factory()->create(['name' => 'Southampton', 'country_id' => $this->uk->id]);

    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-931', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => $this->toyota->id, 'chassis_no' => 'NHP10-1234567', 'purchase_price' => 850000,
        'purchase_currency' => 'JPY', 'destination_country_id' => $this->pakistan->id,
        'accessories' => ['sun_roof'],
    ], $this->user);
});

describe('the drawer prop', function () {
    it('is shut without ?car', function () {
        $this->actingAs($this->user)
            ->get(route('board'))
            ->assertInertia(fn (Assert $page) => $page->where('drawer', null));
    });

    it('opens the car named in the URL, on any page', function (string $route) {
        $this->actingAs($this->user)
            ->get(route($route, ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.id', $this->car->id)
                ->where('drawer.folderNo', '26-931')
                ->where('drawer.stage', 'car_sale')
                ->where('drawer.destination.port', 'Karachi')
                ->where('drawer.inspection', ['required' => true, 'reason' => 'country'])
                ->where('drawer.accessories', ['sun_roof'])
                ->has('drawer.report', 11)
                ->where('drawer.report.0.key', 'car_sale')
                ->where('drawer.report.0.status', 'current')
                ->where('drawer.report.0.met', 4)
                ->where('drawer.report.0.total', 7)
                ->where('drawer.report.4.status', 'locked'));
    })->with(['board', 'dashboard']);

    it('stays shut for an unknown or malformed car', function (string $car) {
        $this->actingAs($this->user)
            ->get(route('board', ['car' => $car]))
            ->assertInertia(fn (Assert $page) => $page->where('drawer', null));
    })->with(['99999', 'abc', '1; drop']);

    it('reloads on its own, leaving the page props alone', function () {
        // The asset version the server expects, from a normal page load.
        $version = $this->actingAs($this->user)->get(route('board'))->viewData('page')['version'];

        $this->actingAs($this->user)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => (string) $version,
                'X-Inertia-Partial-Component' => 'board/Index',
                'X-Inertia-Partial-Data' => 'drawer',
            ])
            ->get(route('board', ['car' => $this->car->id]))
            ->assertJsonPath('props.drawer.folderNo', '26-931')
            ->assertJsonMissingPath('props.cars');
    });
});

describe('Edit identity', function () {
    function editIdentity(array $input)
    {
        return test()->actingAs(test()->user)
            ->from(route('board', ['car' => test()->car->id]))
            ->patch(route('cars.identity', test()->car), [
                'folder_no' => '26-931', 'reference_no' => 'REF-1', 'chassis_no' => 'NHP10-1234567',
                'destination_country_id' => test()->pakistan->id,
                ...$input,
            ]);
    }

    it('saves the numbers and comes back to the open car', function () {
        editIdentity(['folder_no' => '26-950', 'reference_no' => 'REF-9', 'chassis_no' => ' nhp10 - 7654321 '])
            ->assertRedirect(route('board', ['car' => $this->car->id]))
            ->assertSessionHas('toast', ['key' => 'drawer.identitySaved', 'params' => ['folder' => '26-950']]);

        expect($this->car->fresh()->only('folder_no', 'reference_no', 'chassis_no'))->toBe([
            'folder_no' => '26-950', 'reference_no' => 'REF-9', 'chassis_no' => 'NHP10-7654321',
        ]);
    });

    it('keeps its own numbers, refuses another car\'s', function () {
        Car::factory()->for($this->toyota)->create(['folder_no' => '26-999', 'chassis_no' => 'TAKEN-1']);

        editIdentity([])->assertSessionHasNoErrors();
        editIdentity(['folder_no' => '26-999', 'chassis_no' => 'taken-1'])
            ->assertSessionHasErrors(['folder_no', 'chassis_no']);
    });

    it('applies the inspection rule again when the destination changes', function () {
        editIdentity(['destination_country_id' => $this->uk->id]);

        $car = $this->car->fresh();
        expect($car->carSale->inspection_required)->toBe('no')
            ->and($car->destination_port_id)->toBe($this->southampton->id);

        editIdentity(['destination_country_id' => $this->pakistan->id]);
        expect($this->car->fresh()->carSale->inspection_required)->toBe('yes');
    });

    it('keeps inspection when the client asked for it', function () {
        $this->car->forceFill(['inspection_override' => true])->save();

        editIdentity(['destination_country_id' => $this->uk->id]);

        expect($this->car->fresh()->carSale->inspection_required)->toBe('yes');
    });

    it('leaves Car Sale alone when the destination does not change', function () {
        $this->car->carSale->update(['inspection_required' => 'no']);

        editIdentity(['reference_no' => 'REF-2']);

        expect($this->car->fresh()->carSale->inspection_required)->toBe('no');
    });

    it('keeps a destination since switched off, refuses picking a switched-off one', function () {
        $this->pakistan->update(['is_active' => false]);
        $closed = Country::factory()->inactive()->create();

        editIdentity([])->assertSessionHasNoErrors();
        editIdentity(['destination_country_id' => $closed->id])->assertSessionHasErrors('destination_country_id');
    });

    it('is closed for cars no longer active', function () {
        $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();

        editIdentity(['reference_no' => 'REF-X'])->assertForbidden();
        expect($this->car->fresh()->reference_no)->toBe('REF-1');
    });

    it('needs the numbers', function () {
        editIdentity(['folder_no' => '', 'reference_no' => ' ', 'chassis_no' => ''])
            ->assertSessionHasErrors(['folder_no', 'reference_no', 'chassis_no']);
    });

    it('can clear the destination', function () {
        app(UpdateCarIdentity::class)->handle($this->car, [
            'folder_no' => '26-931', 'reference_no' => 'REF-1', 'chassis_no' => 'NHP10-1234567',
            'destination_country_id' => null,
        ]);

        $car = $this->car->fresh();
        expect($car->destination_port_id)->toBeNull()
            ->and($car->carSale->inspection_required)->toBe('no');
    });
});
