<?php

use App\Actions\Cars\CreateCar;
use App\Models\ActivityLog;
use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\Dealer;
use App\Models\Document;
use App\Models\InspectionCompany;
use App\Models\Make;
use App\Models\ReauctionRecord;
use App\Models\RepairCycle;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $this->user = User::factory()->create();
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-961', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-9991234',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);

    // At Insp & Ship with a failed inspection.
    $this->car->carSale()->updateOrCreate([], ['inspection_required' => 'yes']);
    foreach (['car_sale', 'data_entry', 'inland', 'export_cert'] as $stage) {
        $this->car->completions()->create(['stage' => $stage, 'completed_at' => now()]);
    }
    $this->car->inspection()->updateOrCreate([], [
        'apply_inspection' => true, 'inspection_company_id' => InspectionCompany::factory()->create()->id,
        'inspection_date' => '2026-11-18', 'inspection_result' => 'failed', 'booking_status' => 'confirmed',
        'fail_reason' => 'Rust on the rear arch',
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function inspectionCall(string $action, array $data = [], string $method = 'post')
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->{$method}(route("cars.inspection.{$action}", test()->car), $data);
}

function rulesNow(): StageRules
{
    return StageRules::for(CarStateBuilder::for(test()->car->fresh()));
}

/** Repair chosen, its details filled and marked done with the customer's answer. */
function repairedWith(string $approval): void
{
    inspectionCall('decide', ['decision' => 'repair']);
    Document::factory()->for(test()->car)->type('repair_invoice')->create();
    inspectionCall('repair', [
        'actual_cost' => ['amount' => '64000', 'currency' => 'JPY'],
        'repair_date' => '2026-11-19',
        'customer_approval' => $approval,
    ], 'patch');
    inspectionCall('repair-done');
}

function reinspect(string $result)
{
    return inspectionCall('reinspection', [
        'result' => $result, 're_inspection_date' => '2026-11-20',
        're_inspection_cost' => ['amount' => '15000', 'currency' => 'JPY'],
    ]);
}

describe('choosing the next action', function () {
    it('opens repair cycle 1 for repair', function () {
        inspectionCall('decide', ['decision' => 'repair'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast', ['key' => 'inspection.toast.repair', 'params' => ['folder' => '26-961']]);

        $cycle = RepairCycle::sole();
        expect($cycle->only('cycle_number', 'status', 'failure_reason', 'created_by'))->toBe([
            'cycle_number' => 1, 'status' => 'open', 'failure_reason' => 'Rust on the rear arch', 'created_by' => $this->user->id,
        ])
            ->and($this->car->inspection->fresh()->repair_decision)->toBe('repair')
            ->and(rulesNow()->missing('insp_ship'))->toBe(['insp_ship.re_inspection_customer_approval'])
            ->and(ActivityLog::where('type', 'inspection')->sole()->only('field', 'new_value'))
            ->toBe(['field' => 'inspection.decision', 'new_value' => 'repair']);
    });

    it('opens a re-auction record with the purchase price for re-auction', function () {
        inspectionCall('decide', ['decision' => 're_auction'])->assertSessionHasNoErrors();

        $record = ReauctionRecord::sole();
        expect($record->only('status', 'reason', 'purchase_price', 'purchase_currency', 'requested_by'))->toBe([
            'status' => 'requested', 'reason' => 'Rust on the rear arch', 'purchase_price' => '850000.00',
            'purchase_currency' => 'JPY', 'requested_by' => $this->user->id,
        ]);

        $rules = rulesNow();
        expect($rules->blockers('insp_ship'))->toBe([StageRules::BLOCK_REAUCTION_CHOSEN])
            ->and($rules->canComplete('insp_ship'))->toBeFalse();
    });

    it('needs the failure reason first', function () {
        $this->car->inspection->update(['fail_reason' => null]);

        inspectionCall('decide', ['decision' => 'repair'])->assertSessionHasErrors('fail_reason');
        expect(RepairCycle::count())->toBe(0);
    });

    it('never changes a decision once made', function () {
        inspectionCall('decide', ['decision' => 'repair']);

        inspectionCall('decide', ['decision' => 're_auction'])->assertSessionHasErrors('decision');
        inspectionCall('decide', ['decision' => 'repair'])->assertSessionHasErrors('decision');
        expect(RepairCycle::count())->toBe(1)->and(ReauctionRecord::count())->toBe(0);
    });

    it('fixes the result, reason and apply fields once decided', function () {
        inspectionCall('decide', ['decision' => 'repair']);

        $this->actingAs($this->user)
            ->patch(route('cars.stages.update', ['car' => $this->car, 'stage' => 'insp_ship']), [
                'field' => 'insp_ship.inspection_result', 'value' => 'pass',
            ])
            ->assertSessionHasErrors(['value' => __('stage_locks.inspection_decided')]);

        expect($this->car->inspection->fresh()->inspection_result)->toBe('failed');
    });

    it('works only on a failed inspection at Insp & Ship, on active cars', function () {
        $this->car->inspection->update(['inspection_result' => 'pass']);
        inspectionCall('decide', ['decision' => 'repair'])->assertSessionHasErrors('inspection');

        $this->car->inspection->update(['inspection_result' => 'failed']);
        $this->car->completions()->where('stage', 'export_cert')->delete();
        inspectionCall('decide', ['decision' => 'repair'])->assertSessionHasErrors('inspection');

        $this->car->completions()->create(['stage' => 'export_cert', 'completed_at' => now()]);
        $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();
        inspectionCall('decide', ['decision' => 'repair'])->assertForbidden();

        expect(RepairCycle::count())->toBe(0);
    });

    it('refuses an unknown decision', function () {
        inspectionCall('decide', ['decision' => 'scrap'])->assertSessionHasErrors('decision');
    });
});

describe('the repair', function () {
    it('saves only the fields sent', function () {
        inspectionCall('decide', ['decision' => 'repair']);

        inspectionCall('repair', ['quoted_cost' => ['amount' => '60000', 'currency' => 'JPY']], 'patch')->assertSessionHasNoErrors();
        inspectionCall('repair', ['notes' => 'Panel beaten'], 'patch')->assertSessionHasNoErrors();

        expect(RepairCycle::sole()->only('quoted_cost', 'quoted_cost_currency', 'notes', 'actual_cost'))->toBe([
            'quoted_cost' => '60000.00', 'quoted_cost_currency' => 'JPY', 'notes' => 'Panel beaten', 'actual_cost' => null,
        ]);
    });

    it('checks dates, currencies and the customer answer', function () {
        inspectionCall('decide', ['decision' => 'repair']);

        inspectionCall('repair', [
            'repair_date' => '2026-11-21',
            'actual_cost' => ['amount' => '100', 'currency' => 'XYZ'],
            'customer_approval' => 'maybe',
        ], 'patch')->assertSessionHasErrors(['repair_date', 'actual_cost.currency', 'customer_approval']);
    });

    it('needs a decision of repair first', function () {
        inspectionCall('repair', ['notes' => 'x'], 'patch')->assertSessionHasErrors('repair');
    });

    it('can be marked done only with the date, actual cost and customer answer', function () {
        inspectionCall('decide', ['decision' => 'repair']);

        inspectionCall('repair-done')->assertSessionHasErrors(['repair_date', 'actual_cost', 'customer_approval', 'repair_invoice']);
        expect(RepairCycle::sole()->status)->toBe('open');
    });

    it('asks for a re-inspection when the customer agreed', function () {
        repairedWith('yes');

        $cycle = RepairCycle::sole();
        expect($cycle->status)->toBe('repair_completed')
            ->and($cycle->re_inspection_requested)->toBeTrue()
            ->and($cycle->repair_completed_at)->not->toBeNull()
            ->and(rulesNow()->missing('insp_ship'))
            ->toBe(['insp_ship.re_inspection_cost', 'insp_ship.re_inspection_date', 'insp_ship.re_inspection_result']);
    });

    it('finishes with the repair invoice, no re-inspection, when the customer declined', function () {
        repairedWith('no');

        expect(RepairCycle::sole()->re_inspection_requested)->toBeFalse()
            ->and(rulesNow()->missing('insp_ship'))->toBe([]);

        Document::query()->where('type', 'repair_invoice')->delete();
        expect(rulesNow()->missing('insp_ship'))->toBe(['doc.repair_invoice']);

        reinspect('pass')->assertSessionHasErrors('reinspection');
    });

    it('cannot be changed once marked done', function () {
        repairedWith('yes');

        inspectionCall('repair', ['notes' => 'late note'], 'patch')->assertSessionHasErrors('repair');
        inspectionCall('repair-done')->assertSessionHasErrors('repair');
    });
});

describe('the re-inspection', function () {
    it('passes: only the new IC is left, then the stage completes', function () {
        repairedWith('yes');
        $this->car->inspection->update(['ic_issue_date' => null]);

        reinspect('pass')->assertSessionHasNoErrors()->assertSessionHas('toast.key', 'inspection.toast.reinspection_pass');

        expect(RepairCycle::sole()->only('status', 're_inspection_result', 're_inspection_cost'))->toBe([
            'status' => 're_inspection_passed', 're_inspection_result' => 'pass', 're_inspection_cost' => '15000.00',
        ])->and(rulesNow()->missing('insp_ship'))->toBe(['insp_ship.ic_issue_date']);

        $this->car->inspection->update(['ic_issue_date' => '2026-11-20']);

        $this->actingAs($this->user)->post(route('cars.stages.complete', ['car' => $this->car, 'stage' => 'insp_ship']))
            ->assertSessionHasNoErrors();
        expect(rulesNow()->currentStage())->toBe('forwarder');
    });

    it('fails: the cycle closes and a new decision opens cycle 2', function () {
        repairedWith('yes');

        reinspect('failed')->assertSessionHasNoErrors();

        expect(RepairCycle::sole()->only('status', 're_inspection_result'))
            ->toBe(['status' => 're_inspection_failed', 're_inspection_result' => 'failed'])
            ->and($this->car->inspection->fresh()->repair_decision)->toBeNull()
            ->and(rulesNow()->missing('insp_ship'))->toBe(['insp_ship.repair_decision']);

        inspectionCall('decide', ['decision' => 'repair'])->assertSessionHasNoErrors();

        expect(RepairCycle::orderBy('cycle_number')->pluck('status', 'cycle_number')->all())
            ->toBe([1 => 're_inspection_failed', 2 => 'open']);
    });

    it('can go to re-auction after a failed re-inspection', function () {
        repairedWith('yes');
        reinspect('failed');

        inspectionCall('decide', ['decision' => 're_auction'])->assertSessionHasNoErrors();

        expect(ReauctionRecord::sole()->status)->toBe('requested');
    });

    it('needs a repair waiting for it', function () {
        reinspect('pass')->assertSessionHasErrors('reinspection');
    });

    it('needs a date not in the future and a cost', function () {
        repairedWith('yes');

        inspectionCall('reinspection', ['result' => 'pass', 're_inspection_date' => '2026-11-21'])
            ->assertSessionHasErrors(['re_inspection_date', 're_inspection_cost']);
    });
});

describe('the re-auction sale', function () {
    beforeEach(function () {
        inspectionCall('decide', ['decision' => 're_auction']);
        $this->site = AuctionSite::factory()->create(['name' => 'USS Tokyo', 'is_active' => true]);
    });

    function sell(array $data)
    {
        return inspectionCall('sell', [
            'sale_method' => 'auction_site_sale', 'sale_date' => '2026-11-20',
            'sale_price' => ['amount' => '700000', 'currency' => 'JPY'], ...$data,
        ]);
    }

    it('works out the loss and closes the car as Partially Completed', function () {
        sell(['auction_site_id' => $this->site->id, 'lot_no' => '4021'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast.key', 'inspection.toast.sold');

        $record = ReauctionRecord::sole();
        expect($record->only('status', 'sale_method', 'auction_site_id', 'lot_no', 'sale_price', 'profit_loss', 'profit_loss_currency', 'recorded_by'))
            ->toBe([
                'status' => 'completed', 'sale_method' => 'auction_site_sale', 'auction_site_id' => $this->site->id,
                'lot_no' => '4021', 'sale_price' => '700000.00', 'profit_loss' => '-150000.00',
                'profit_loss_currency' => 'JPY', 'recorded_by' => $this->user->id,
            ]);

        $car = $this->car->fresh();
        expect($car->lifecycle_status)->toBe('partially_completed')
            ->and($car->current_stage)->toBe(9)
            ->and($car->archived_at)->not->toBeNull()
            ->and($car->stageHistory()->where('stage', 'insp_ship')->whereNull('exited_at')->exists())->toBeFalse()
            ->and(ActivityLog::where('field', 'inspection.sold')->sole()->new_value)->toBe('-150000.00 JPY');
    });

    it('leaves profit or loss out when the currencies differ', function () {
        sell(['auction_site_id' => $this->site->id, 'sale_price' => ['amount' => '5000', 'currency' => 'USD']]);

        expect(ReauctionRecord::sole()->only('profit_loss', 'profit_loss_currency'))
            ->toBe(['profit_loss' => null, 'profit_loss_currency' => null]);
    });

    it('needs a buyer or a dealer for a local sale', function () {
        sell(['sale_method' => 'local_sale'])->assertSessionHasErrors(['buyer_name' => __('inspection.buyer_needed')]);

        $dealer = Dealer::factory()->create();
        sell(['sale_method' => 'local_sale', 'dealer_id' => $dealer->id])->assertSessionHasNoErrors();

        expect(ReauctionRecord::sole()->only('sale_method', 'dealer_id', 'auction_site_id'))
            ->toBe(['sale_method' => 'local_sale', 'dealer_id' => $dealer->id, 'auction_site_id' => null]);
    });

    it('needs the auction site for an auction site sale', function () {
        sell([])->assertSessionHasErrors('auction_site_id');
    });

    it('is recorded only once', function () {
        sell(['auction_site_id' => $this->site->id]);

        // The car is closed now, so the second attempt is refused outright.
        sell(['auction_site_id' => $this->site->id])->assertForbidden();
        expect(ReauctionRecord::sole()->sale_price)->toBe('700000.00');
    });

    it('keeps other stages shut while the re-auction is in progress', function () {
        expect(rulesNow()->blockers('forwarder'))->toContain(StageRules::BLOCK_REAUCTION_IN_PROGRESS);
    });
});

describe('what the drawer gets', function () {
    it('gives nothing before a failure', function () {
        $this->car->inspection->update(['inspection_result' => 'pass']);

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page->where('drawer.inspectionFailure', null));
    });

    it('gives the cycle in play, the history and the total cost', function () {
        repairedWith('yes');
        reinspect('failed');
        inspectionCall('decide', ['decision' => 'repair']);
        inspectionCall('repair', ['actual_cost' => ['amount' => '20000', 'currency' => 'JPY']], 'patch');

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.inspectionFailure.decision', 'repair')
                ->where('drawer.inspectionFailure.failReason', 'Rust on the rear arch')
                ->where('drawer.inspectionFailure.cycle.number', 2)
                ->where('drawer.inspectionFailure.cycle.actualCost', ['amount' => '20000.00', 'currency' => 'JPY'])
                ->where('drawer.inspectionFailure.cycles.0.status', 're_inspection_failed')
                ->where('drawer.inspectionFailure.totalRepairCost', ['amount' => '84000.00', 'currency' => 'JPY'])
                ->where('drawer.inspectionFailure.reauction', null));
    });

    it('gives the re-auction with choices for the sale', function () {
        inspectionCall('decide', ['decision' => 're_auction']);
        AuctionSite::factory()->create(['is_active' => true]);

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.inspectionFailure.reauction.status', 'requested')
                ->where('drawer.inspectionFailure.reauction.purchasePrice', ['amount' => '850000.00', 'currency' => 'JPY'])
                ->has('drawer.inspectionFailure.auctionSites', 1));
    });
});
