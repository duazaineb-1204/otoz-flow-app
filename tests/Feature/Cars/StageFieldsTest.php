<?php

use App\Actions\Cars\CreateCar;
use App\Actions\Cars\UpdateStageField;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\Make;
use App\Models\User;
use App\Services\Flow\CarState;
use App\Services\Flow\StageFields;
use App\Services\Flow\StageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->toyota = Make::factory()->create(['name' => 'Toyota']);
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-931', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => $this->toyota->id, 'chassis_no' => 'NHP10-1234567', 'purchase_price' => 850000,
        'purchase_currency' => 'JPY',
    ], $this->user);
});

function setField(string $stage, string $field, mixed $value)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->patch(route('cars.stages.update', ['car' => test()->car, 'stage' => $stage]), [
            'field' => $field,
            'value' => $value,
        ]);
}

describe('editing the current stage', function () {
    it('saves a field, logs it, and comes back to the car', function () {
        setField('car_sale', 'car_sale.vehicle_check', 'yes')
            ->assertRedirect(route('board', ['car' => $this->car->id]))
            ->assertSessionHasNoErrors();

        expect($this->car->carSale->fresh()->vehicle_check)->toBe('yes');

        $log = ActivityLog::where('type', 'field')->sole();
        expect($log->only('user_id', 'type', 'stage', 'field', 'old_value', 'new_value'))->toBe([
            'user_id' => $this->user->id, 'type' => 'field', 'stage' => 'car_sale',
            'field' => 'car_sale.vehicle_check', 'old_value' => null, 'new_value' => 'yes',
        ]);
    });

    it('logs nothing when the value does not change', function () {
        setField('car_sale', 'car_sale.import_rule', 'pending');

        expect(ActivityLog::where('type', 'field')->count())->toBe(0);
    });

    it('takes ticks as booleans and yes/no as text', function () {
        setField('car_sale', 'car_sale.customer_approval', '1');
        setField('car_sale', 'car_sale.inspection_required', 'yes');

        $sale = $this->car->carSale->fresh();
        expect($sale->customer_approval)->toBeTrue()
            ->and($sale->inspection_required)->toBe('yes')
            ->and(ActivityLog::where('field', 'car_sale.customer_approval')->value('new_value'))->toBe('yes');
    });

    it('lets a field be cleared', function () {
        setField('car_sale', 'car_sale.auction_payment', 'invoice_paid');
        setField('car_sale', 'car_sale.auction_payment', '');

        expect($this->car->carSale->fresh()->auction_payment)->toBeNull();
    });

    it('moves the car forward in the rules as fields fill', function () {
        foreach ([
            'car_sale.vehicle_check' => 'yes', 'car_sale.customer_approval' => true,
            'car_sale.auction_payment' => 'invoice_paid',
        ] as $field => $value) {
            setField('car_sale', $field, $value)->assertSessionHasNoErrors();
        }

        $this->actingAs($this->user)
            ->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.report.0.missing', [])
                ->where('drawer.report.0.canComplete', true)
                ->where('drawer.fields.car_sale.0.value', 'yes'));
    });
});

describe('what the endpoint refuses', function () {
    it('refuses values a field does not allow', function (string $field, mixed $value) {
        setField('car_sale', $field, $value)->assertSessionHasErrors('value');
    })->with([
        ['car_sale.vehicle_check', 'maybe'],
        ['car_sale.inspection_required', 'true'],
        ['car_sale.customer_approval', 'banana'],
        ['car_sale.customer_approval', null],
    ]);

    it('refuses a field of another stage, or one that does not exist', function () {
        setField('car_sale', 'finance.payment_status', 'fully_paid')->assertSessionHasErrors('field');
        setField('car_sale', 'car_sale.secret', 'x')->assertSessionHasErrors('field');
        $this->actingAs($this->user)
            ->patch("/cars/{$this->car->id}/stages/customs", ['field' => 'x', 'value' => 'y'])
            ->assertNotFound();
    });

    it('refuses a stage the car has not reached', function () {
        setField('finance', 'finance.payment_status', 'fully_paid')
            ->assertSessionHasErrors(['value' => 'This stage is not open yet. Complete the current stage first.']);

        expect($this->car->finance()->exists())->toBeFalse();
    });

    it('refuses the folder and chassis numbers (Edit identity changes them)', function () {
        setField('data_entry', 'car.folder_no', '26-1')->assertSessionHasErrors('value');
        expect($this->car->fresh()->folder_no)->toBe('26-931');
    });

    it('refuses cars that are no longer active', function () {
        $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();

        setField('car_sale', 'car_sale.vehicle_check', 'yes')->assertForbidden();
    });

    it('requires signing in', function () {
        $this->patch(route('cars.stages.update', ['car' => $this->car, 'stage' => 'car_sale']), [
            'field' => 'car_sale.vehicle_check', 'value' => 'yes',
        ])->assertRedirect(route('login'));
    });

    it('explains locks in the user\'s language', function () {
        $this->user->forceFill(['locale' => 'ja'])->save();

        setField('finance', 'finance.payment_status', 'fully_paid')
            ->assertSessionHasErrors(['value' => 'このステージはまだ開いていません。先に現在のステージを完了してください。']);
    });
});

describe('when a stage is open (lock reasons)', function () {
    /** The lock reason of a field, for a hand-built car state. */
    function lockFor(string $stage, string $key, array $state): ?string
    {
        $car = test()->car;
        $carState = CarState::make($state);

        return StageFields::lockReason(StageFields::find($stage, $key), $stage, $car, StageRules::for($carState), $carState);
    }

    it('opens the current stage and keeps the others shut', function () {
        $atDataEntry = ['completed' => ['car_sale']];

        expect(lockFor('data_entry', 'car.purchase_date', $atDataEntry))->toBeNull()
            ->and(lockFor('car_sale', 'car_sale.vehicle_check', $atDataEntry))->toBe('stage_done')
            ->and(lockFor('finance', 'finance.payment_status', $atDataEntry))->toBe('stage_locked')
            ->and(lockFor('accessories', 'accessories.acc_required', $atDataEntry))->toBe('stage_skipped');
    });

    it('opens the Pakistan side of Export Cert after the Japan side', function () {
        $atExportCert = ['completed' => ['car_sale', 'data_entry', 'inland']];
        $japanDone = [...$atExportCert,
            'car' => ['has_shaken' => false],
            'stages' => ['export_cert' => ['ad_received_date' => '2026-11-05', 'issue_ec_date' => '2026-11-08', 'ec_expiry_date' => '2027-02-08']],
            'documents' => ['auction_document', 'export_certificate'],
        ];

        expect(lockFor('export_cert', 'export_cert.share_ec', $atExportCert))->toBe('japan_side_first')
            ->and(lockFor('export_cert', 'export_cert.ad_received_date', $atExportCert))->toBeNull()
            ->and(lockFor('export_cert', 'export_cert.share_ec', $japanDone))->toBeNull();
    });

    it('holds BL Release until Finance is fully paid', function () {
        $atBl = ['completed' => ['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance']];

        expect(lockFor('bl_release', 'bl_release.bl_dispatch_method', $atBl))->toBe('not_fully_paid')
            ->and(lockFor('bl_release', 'bl_release.bl_dispatch_method', [...$atBl,
                'stages' => ['finance' => ['payment_status' => 'fully_paid']],
            ]))->toBeNull();
    });

    it('hides fields that do not apply yet', function () {
        $atBl = ['completed' => ['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance'],
            'stages' => ['finance' => ['payment_status' => 'fully_paid']]];

        expect(lockFor('bl_release', 'bl_release.bl_courier_tracking_id', $atBl))->toBe('hidden')
            ->and(lockFor('bl_release', 'bl_release.bl_courier_tracking_id', [...$atBl,
                'stages' => [...$atBl['stages'], 'bl_release' => ['bl_dispatch_method' => 'courier']],
            ]))->toBeNull();
    });
});

describe('saving values (the action)', function () {
    it('saves money with its currency', function () {
        app(UpdateStageField::class)->handle($this->car, 'data_entry', StageFields::find('data_entry', 'car.purchase_price'),
            ['amount' => '1200.50', 'currency' => 'USD'], $this->user);

        $car = $this->car->fresh();
        expect($car->purchase_price)->toBe('1200.50')
            ->and($car->purchase_currency)->toBe('USD')
            ->and(ActivityLog::where('type', 'field')->sole()->only('old_value', 'new_value'))
            ->toBe(['old_value' => '850000.00 JPY', 'new_value' => '1200.50 USD']);
    });

    it('creates the stage row on the first value', function () {
        expect($this->car->finance)->toBeNull();

        app(UpdateStageField::class)->handle($this->car, 'finance', StageFields::find('finance', 'finance.payment_status'),
            'partially_paid', $this->user);

        expect($this->car->fresh()->finance->payment_status)->toBe('partially_paid');
    });

    it('works out the IC expiry from its issue date and validity', function () {
        $action = app(UpdateStageField::class);
        $action->handle($this->car, 'insp_ship', StageFields::find('insp_ship', 'insp_ship.ic_issue_date'), '2026-11-30', $this->user);
        $action->handle($this->car, 'insp_ship', StageFields::find('insp_ship', 'insp_ship.ic_validity_months'), 3, $this->user);

        expect($this->car->fresh()->inspection->ic_expiry_date->toDateString())->toBe('2027-02-28');
    });

    it('clears a model that does not belong to a new make', function () {
        $aqua = CarModel::factory()->for($this->toyota)->create();
        $honda = Make::factory()->create();
        $this->car->forceFill(['car_model_id' => $aqua->id])->save();

        app(UpdateStageField::class)->handle($this->car, 'data_entry', StageFields::find('data_entry', 'car.make_id'), $honda->id, $this->user);

        expect($this->car->fresh()->car_model_id)->toBeNull();
    });
});

it('gives the drawer every stage\'s fields with value, choices and lock', function () {
    $this->actingAs($this->user)
        ->get(route('board', ['car' => $this->car->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('drawer.fields.car_sale', 8)
            ->where('drawer.fields.car_sale.1.key', 'car_sale.import_rule')
            ->where('drawer.fields.car_sale.1.value', 'pending')
            ->where('drawer.fields.car_sale.1.lock', null)
            ->where('drawer.fields.car_sale.0.options.1', ['value' => 'same_match', 'label' => 'same_match'])
            ->where('drawer.fields.finance.1.lock', 'stage_locked')
            ->where('drawer.fields.data_entry.4.options.0', ['value' => $this->toyota->id, 'label' => 'Toyota'])
            ->where('drawer.fields.data_entry.7.value', ['amount' => '850000.00', 'currency' => 'JPY'])
            ->where('drawer.fields.insp_ship.1.visible', false));
});
