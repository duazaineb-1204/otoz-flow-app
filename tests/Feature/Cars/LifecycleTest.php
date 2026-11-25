<?php

use App\Actions\Cars\CreateCar;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Make;
use App\Models\ReauctionRecord;
use App\Models\StageHistory;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $this->user = User::factory()->create();
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-991', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-9921234',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);
    $this->car->carSale()->updateOrCreate([], ['inspection_required' => 'no', 'accessories_required' => 'no', 'vehicle_check' => 'yes']);
    $this->car->forceFill(['has_shaken' => false])->save();
});

afterEach(fn () => Carbon::setTestNow());

/** Mark every stage before `$stage` done and set current_stage to match. */
function lifeAt(Car $car, string $stage): void
{
    $car->blRelease()->updateOrCreate([], ['bl_dispatch_method' => 'surrender']);
    $order = ['car_sale' => 0, 'data_entry' => 1, 'inland' => 1, 'export_cert' => 2, 'forwarder' => 4, 'finance' => 5, 'bl_release' => 6, 'completed' => 9];

    foreach (array_keys($order) as $done) {
        if ($done === $stage) {
            break;
        }
        $car->completions()->create(['stage' => $done, 'completed_at' => now()]);
    }

    $car->forceFill(['current_stage' => $order[$stage]])->save();
}

function lifecycleCall(string $route, array $data = [], string $method = 'post')
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->{$method}(route($route, test()->car), $data);
}

/** Recycle claim done and Completed finished. */
function finishCompleted(Car $car): void
{
    $car->closing()->updateOrCreate([], [
        'recycle_fee' => 9800, 'recycle_fee_currency' => 'JPY', 'recycle_app_date' => '2026-11-18', 'recycle_payment_received' => 'received',
    ]);

    test()->actingAs(test()->user)->post(route('cars.stages.complete', ['car' => $car, 'stage' => 'completed']))
        ->assertSessionHasNoErrors();
}

describe('cancel', function () {
    it('closes and archives the car, with reason, note and stage, and turns Vehicle check to No', function () {
        lifeAt($this->car, 'export_cert');
        $this->car->stageHistory()->create(['stage' => 'export_cert', 'entered_at' => now()->subDays(2)]);

        lifecycleCall('cars.cancel', ['reason' => 'customer_withdrew', 'note' => 'Buyer backed out'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast', ['key' => 'closing.toast.cancelled', 'params' => ['folder' => '26-991']]);

        $car = $this->car->fresh();
        expect($car->only('lifecycle_status', 'cancel_reason', 'cancel_note', 'cancelled_at_stage'))->toBe([
            'lifecycle_status' => 'cancelled', 'cancel_reason' => 'customer_withdrew', 'cancel_note' => 'Buyer backed out',
            'cancelled_at_stage' => 2,
        ])
            ->and($car->cancelled_at)->not->toBeNull()
            ->and($car->archived_at)->not->toBeNull()
            ->and($car->carSale->vehicle_check)->toBe('no')
            ->and(StageHistory::where('stage', 'export_cert')->whereNull('exited_at')->exists())->toBeFalse()
            ->and(ActivityLog::where('type', 'lifecycle')->sole()->only('field', 'new_value', 'message'))
            ->toBe(['field' => 'lifecycle.cancelled', 'new_value' => 'customer_withdrew', 'message' => 'Buyer backed out']);
    });

    it('needs a reason from the list', function () {
        lifeAt($this->car, 'forwarder');

        lifecycleCall('cars.cancel', [])->assertSessionHasErrors('reason');
        lifecycleCall('cars.cancel', ['reason' => 'changed my mind'])->assertSessionHasErrors('reason');
        lifecycleCall('cars.cancel', ['reason' => 'duplicate_folder', 'note' => str_repeat('x', 2001)])->assertSessionHasErrors('note');

        expect($this->car->fresh()->lifecycle_status)->toBe('active');
    });

    it('is allowed only from Car Sale to Forwarder (C3)', function () {
        lifeAt($this->car, 'finance');

        lifecycleCall('cars.cancel', ['reason' => 'customer_withdrew'])->assertSessionHasErrors('cancel');
        expect($this->car->fresh()->lifecycle_status)->toBe('active');
    });

    it('takes the car off the Board', function () {
        lifeAt($this->car, 'data_entry');
        lifecycleCall('cars.cancel', ['reason' => 'duplicate_folder']);

        $this->actingAs($this->user)->get(route('board'))
            ->assertInertia(fn (Assert $page) => $page->has('cars', 0));
    });

    it('cannot be done twice', function () {
        lifeAt($this->car, 'car_sale');
        lifecycleCall('cars.cancel', ['reason' => 'duplicate_folder']);

        lifecycleCall('cars.cancel', ['reason' => 'duplicate_folder'])->assertForbidden();
    });
});

describe('release', function () {
    beforeEach(function () {
        lifeAt($this->car, 'forwarder');
        lifecycleCall('cars.cancel', ['reason' => 'auction_payment_failed']);
        Carbon::setTestNow(now()->addDays(3));
    });

    it('brings the car back to the same stage with a fresh clock', function () {
        lifecycleCall('cars.release')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast.key', 'closing.toast.released');

        $car = $this->car->fresh();
        expect($car->only('lifecycle_status', 'cancel_reason', 'cancelled_at', 'cancelled_at_stage', 'archived_at', 'current_stage'))->toBe([
            'lifecycle_status' => 'active', 'cancel_reason' => null, 'cancelled_at' => null,
            'cancelled_at_stage' => null, 'archived_at' => null, 'current_stage' => 4,
        ])
            ->and($car->stage_entered_at->equalTo(now()))->toBeTrue()
            ->and($car->carSale->vehicle_check)->toBe('yes')
            ->and($car->stageHistory()->where('stage', 'forwarder')->whereNull('exited_at')->exists())->toBeTrue();
    });

    it('is refused for a car that is not cancelled', function () {
        lifecycleCall('cars.release');

        lifecycleCall('cars.release')->assertForbidden();
    });

    it('is refused once the cancelled stage is no longer cancellable', function () {
        config(['flow.cancellable_stages' => [0, 1, 2, 3]]);

        lifecycleCall('cars.release')->assertSessionHasErrors('release');
        expect($this->car->fresh()->lifecycle_status)->toBe('cancelled');
    });
});

describe('completing the last stage', function () {
    beforeEach(fn () => lifeAt($this->car, 'completed'));

    it('makes the car Partially Completed while claims are open, and archives it', function () {
        finishCompleted($this->car);

        $car = $this->car->fresh();
        expect($car->lifecycle_status)->toBe('partially_completed')
            ->and($car->archived_at)->not->toBeNull()
            ->and(ActivityLog::where('field', 'lifecycle.status')->sole()->only('old_value', 'new_value'))
            ->toBe(['old_value' => 'active', 'new_value' => 'partially_completed']);
    });

    it('makes the car Fully Completed when every claim is already done', function () {
        $this->car->forceFill(['delay_claim_status' => 'not_applicable', 'rebate_claim_status' => 'received'])->save();

        finishCompleted($this->car);

        expect($this->car->fresh()->lifecycle_status)->toBe('fully_completed');
    });

    it('moves a Partially Completed car to Fully Completed as its claims close', function () {
        finishCompleted($this->car);
        $archivedAt = $this->car->fresh()->archived_at;
        Carbon::setTestNow(now()->addDay());

        lifecycleCall('cars.claims', ['claim' => 'delay', 'status' => 'completed'], 'patch')->assertSessionHasNoErrors();
        expect($this->car->fresh()->lifecycle_status)->toBe('partially_completed');

        lifecycleCall('cars.claims', ['claim' => 'rebate', 'status' => 'not_applicable'], 'patch')->assertSessionHasNoErrors();

        $car = $this->car->fresh();
        expect($car->lifecycle_status)->toBe('fully_completed')
            // Archived once: the first closing date stays.
            ->and($car->archived_at->equalTo($archivedAt))->toBeTrue();
    });

    it('counts the shaken claim only for cars that had shaken', function () {
        $this->car->forceFill(['has_shaken' => true, 'delay_claim_status' => 'completed', 'rebate_claim_status' => 'completed'])->save();

        finishCompleted($this->car);
        expect($this->car->fresh()->lifecycle_status)->toBe('partially_completed');

        lifecycleCall('cars.claims', ['claim' => 'shaken', 'status' => 'pending'], 'patch');
        expect($this->car->fresh()->lifecycle_status)->toBe('partially_completed');

        lifecycleCall('cars.claims', ['claim' => 'shaken', 'status' => 'claimed'], 'patch');
        expect($this->car->fresh()->lifecycle_status)->toBe('fully_completed');
    });
});

describe('claims', function () {
    it('use each claim’s own values', function () {
        lifeAt($this->car, 'completed');

        lifecycleCall('cars.claims', ['claim' => 'delay', 'status' => 'claimed'], 'patch')->assertSessionHasErrors('status');
        lifecycleCall('cars.claims', ['claim' => 'insurance', 'status' => 'completed'], 'patch')->assertSessionHasErrors('claim');
        lifecycleCall('cars.claims', ['claim' => 'shaken', 'status' => 'claimed'], 'patch')->assertSessionHasErrors('claim');
    });

    it('are worked only at Completed or on a Partially Completed car', function () {
        lifeAt($this->car, 'finance');

        lifecycleCall('cars.claims', ['claim' => 'delay', 'status' => 'received'], 'patch')->assertSessionHasErrors('claim');

        $this->car->forceFill(['lifecycle_status' => 'fully_completed'])->save();
        lifecycleCall('cars.claims', ['claim' => 'delay', 'status' => 'received'], 'patch')->assertForbidden();
    });

    it('are logged', function () {
        lifeAt($this->car, 'completed');

        lifecycleCall('cars.claims', ['claim' => 'rebate', 'status' => 'received'], 'patch');

        expect(ActivityLog::where('type', 'claim')->sole()->only('field', 'old_value', 'new_value'))
            ->toBe(['field' => 'claim.rebate', 'old_value' => null, 'new_value' => 'received']);
    });
});

describe('re-auction', function () {
    it('closes a sold car as Partially Completed, and Fully once its claims are done', function () {
        lifeAt($this->car, 'forwarder');
        $this->car->completions()->where('stage', 'export_cert')->delete();
        $this->car->carSale->update(['inspection_required' => 'yes']);
        $this->car->completions()->create(['stage' => 'export_cert', 'completed_at' => now()]);
        $this->car->inspection()->updateOrCreate([], ['apply_inspection' => true, 'inspection_result' => 'failed', 'fail_reason' => 'Rust']);
        $this->car->forceFill(['current_stage' => 3])->save();

        $this->actingAs($this->user)->post(route('cars.inspection.decide', $this->car), ['decision' => 're_auction']);
        $this->actingAs($this->user)->post(route('cars.inspection.sell', $this->car), [
            'sale_method' => 'local_sale', 'buyer_name' => 'Tokyo Cars', 'sale_date' => '2026-11-20',
            'sale_price' => ['amount' => '700000', 'currency' => 'JPY'],
        ])->assertSessionHasNoErrors();

        expect($this->car->fresh()->lifecycle_status)->toBe('partially_completed')
            ->and(ReauctionRecord::sole()->status)->toBe('completed');

        // The recycle claim is still worked at Completed on the sold car.
        $this->actingAs($this->user)->patch(route('cars.stages.update', ['car' => $this->car, 'stage' => 'completed']), [
            'field' => 'completed.recycle_app_status', 'value' => 'submitted',
        ])->assertSessionHasNoErrors();
        lifecycleCall('cars.claims', ['claim' => 'delay', 'status' => 'not_applicable'], 'patch');
        lifecycleCall('cars.claims', ['claim' => 'rebate', 'status' => 'not_applicable'], 'patch');

        expect($this->car->fresh()->lifecycle_status)->toBe('fully_completed');
    });
});

describe('the archive sweep', function () {
    it('stamps closed cars that have no archive date, and only those', function () {
        $this->car->forceFill(['lifecycle_status' => 'cancelled', 'cancelled_at' => now()->subDay(), 'archived_at' => null])->save();
        $active = Car::factory()->create();

        $this->artisan('flow:process-archives')->expectsOutputToContain('1 car(s) archived.')->assertSuccessful();

        expect($this->car->fresh()->archived_at->equalTo(now()->subDay()))->toBeTrue()
            ->and($active->fresh()->archived_at)->toBeNull();
    });

    it('runs every 15 minutes', function () {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'flow:process-archives'));

        expect($event?->expression)->toBe('*/15 * * * *');
    });
});

describe('what the drawer gets', function () {
    it('offers Cancel from Car Sale to Forwarder, and Release when cancelled', function () {
        lifeAt($this->car, 'export_cert');

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.closing.cancellable', true)
                ->where('drawer.closing.releasable', false)
                ->where('drawer.closing.claims', null));

        lifecycleCall('cars.cancel', ['reason' => 'import_rule_not_met', 'note' => 'Year limit']);

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.closing.cancellable', false)
                ->where('drawer.closing.releasable', true)
                ->where('drawer.closing.cancel.reason', 'import_rule_not_met')
                ->where('drawer.closing.cancel.note', 'Year limit')
                ->where('drawer.closing.cancel.stage', 'export_cert'));
    });

    it('gives the claims checklist at Completed', function () {
        lifeAt($this->car, 'completed');

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.closing.claims.pending', ['recycle', 'delay', 'rebate'])
                ->where('drawer.closing.claims.claims.shaken.applies', false)
                ->where('drawer.closing.claims.editable', true));
    });
});
