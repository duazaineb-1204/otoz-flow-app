<?php

use App\Actions\Cars\CompleteStage;
use App\Actions\Cars\CreateCar;
use App\Models\ActivityLog;
use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\Make;
use App\Models\Port;
use App\Models\ShippingAgent;
use App\Models\StageHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $this->user = User::factory()->create();
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-931', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-1234567',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);
});

afterEach(fn () => Carbon::setTestNow());

/** Fill Car Sale so it can be completed (Add Car filled the rest). */
function fillCarSale(Car $car): void
{
    $car->carSale->update(['vehicle_check' => 'yes', 'customer_approval' => true, 'auction_payment' => 'invoice_paid']);
}

/** Mark stages done directly, as if completed earlier. */
function alreadyCompleted(Car $car, array $stages): void
{
    foreach ($stages as $stage) {
        $car->completions()->create(['stage' => $stage, 'completed_at' => now()]);
    }
}

function completeStage(string $stage)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->post(route('cars.stages.complete', ['car' => test()->car, 'stage' => $stage]));
}

describe('completing a stage', function () {
    it('records it, moves the car on and says where', function () {
        fillCarSale($this->car);
        Carbon::setTestNow(Carbon::parse('2026-11-24 15:00', 'Asia/Tokyo'));

        completeStage('car_sale')
            ->assertRedirect(route('board', ['car' => $this->car->id]))
            ->assertSessionHas('toast', ['key' => 'complete.moved', 'params' => ['folder' => '26-931', 'stage' => 'data_entry']]);

        $car = $this->car->fresh();
        expect($car->completions()->sole()->only('stage', 'completed_by'))->toBe(['stage' => 'car_sale', 'completed_by' => $this->user->id])
            ->and($car->current_stage)->toBe(1)
            ->and($car->stage_entered_at->equalTo(now()))->toBeTrue();
    });

    it('closes the time spent in the stage and opens the next', function () {
        fillCarSale($this->car);
        Carbon::setTestNow(Carbon::parse('2026-11-24 15:00', 'Asia/Tokyo'));

        completeStage('car_sale');

        $history = StageHistory::orderBy('id')->get();
        expect($history)->toHaveCount(2)
            ->and($history[0]->only('stage', 'calendar_days', 'working_days'))
            ->toBe(['stage' => 'car_sale', 'calendar_days' => 4, 'working_days' => 1])
            ->and($history[0]->exited_at)->not->toBeNull()
            ->and($history[1]->stage)->toBe('data_entry')
            ->and($history[1]->exited_at)->toBeNull();
    });

    it('logs who completed it and where the car went', function () {
        fillCarSale($this->car);

        completeStage('car_sale');

        expect(ActivityLog::where('type', 'stage')->sole()->only('user_id', 'stage', 'new_value'))
            ->toBe(['user_id' => $this->user->id, 'stage' => 'car_sale', 'new_value' => 'data_entry']);
    });

    it('keeps current_stage at 1 when Data Entry opens Inland', function () {
        alreadyCompleted($this->car, ['car_sale']);
        $this->car->forceFill([
            'auction_site_id' => AuctionSite::factory()->create()->id,
            'destination_port_id' => Port::factory()->create()->id,
            'shipping_agent_id' => ShippingAgent::factory()->create()->id,
        ])->save();

        $next = app(CompleteStage::class)->handle($this->car, 'data_entry', $this->user);

        expect($next)->toBe('inland')
            ->and($this->car->fresh()->current_stage)->toBe(1);
    });

    it('moves from Inland to Export Cert, as stage 2', function () {
        alreadyCompleted($this->car, ['car_sale', 'data_entry']);
        $this->car->forceFill(['purchase_source' => 'auction_site', 'yard_id' => null])->save();

        // Inland's request fields arrive with the inland step; until then
        // it can't be completed from here.
        expect(fn () => app(CompleteStage::class)->handle($this->car, 'inland', $this->user))
            ->toThrow(ValidationException::class);
        expect($this->car->fresh()->current_stage)->toBe(0);
    });

    it('skips Docs Dispatch after a surrendered BL, straight to Completed', function () {
        alreadyCompleted($this->car, ['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance']);
        $this->car->carSale->update(['inspection_required' => 'no', 'accessories_required' => 'no']);
        $this->car->finance()->create(['payment_status' => 'fully_paid', 'share_final_invoice' => true, 'send_docs_approval' => true]);
        $this->car->blRelease()->create(['bl_dispatch_method' => 'surrender', 'bl_delivery_status' => 'surrendered']);

        completeStage('bl_release')
            ->assertSessionHas('toast', ['key' => 'complete.moved', 'params' => ['folder' => '26-931', 'stage' => 'completed']]);

        expect($this->car->fresh()->current_stage)->toBe(9);
    });

    it('finishes the car after Completed', function () {
        alreadyCompleted($this->car, ['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance', 'bl_release', 'docs_dispatch']);
        $this->car->carSale->update(['inspection_required' => 'no', 'accessories_required' => 'no']);
        $this->car->closing()->create(['recycle_fee' => 5000, 'recycle_fee_currency' => 'JPY', 'recycle_app_date' => '2027-01-10', 'recycle_payment_received' => 'received']);

        completeStage('completed')
            ->assertSessionHas('toast', ['key' => 'complete.finished', 'params' => ['folder' => '26-931']]);

        expect($this->car->fresh()->current_stage)->toBe(9)
            ->and(StageHistory::where('stage', 'completed')->whereNull('exited_at')->count())->toBe(0);
    });
});

describe('what completion refuses', function () {
    it('refuses while items are missing', function () {
        completeStage('car_sale')
            ->assertSessionHasErrors(['stage' => 'Fill the required items first. See "What to do now".']);

        expect($this->car->completions()->count())->toBe(0);
    });

    it('refuses a stage that is not the current one', function () {
        completeStage('finance')->assertSessionHasErrors(['stage' => 'Only the current stage can be completed.']);
    });

    it('refuses twice: the second click finds the stage done', function () {
        fillCarSale($this->car);

        completeStage('car_sale')->assertSessionHasNoErrors();
        completeStage('car_sale')->assertSessionHasErrors('stage');

        expect($this->car->completions()->count())->toBe(1)
            ->and(ActivityLog::where('type', 'stage')->count())->toBe(1);
    });

    it('refuses while something blocks the stage', function () {
        alreadyCompleted($this->car, ['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance']);
        $this->car->carSale->update(['inspection_required' => 'no']);
        $this->car->blRelease()->create(['bl_dispatch_method' => 'email_whatsapp', 'bl_delivery_status' => 'dispatched']);

        completeStage('bl_release')
            ->assertSessionHasErrors(['stage' => 'Something is blocking this stage. See "What to do now".']);
    });

    it('refuses cars no longer active', function () {
        fillCarSale($this->car);
        $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();

        completeStage('car_sale')->assertForbidden();
    });

    it('refuses a stage that does not exist', function () {
        $this->actingAs($this->user)->post("/cars/{$this->car->id}/stages/customs/complete")->assertNotFound();
    });
});

describe('the drawer after completing', function () {
    it('shows where the next completion goes, time per stage and the feed', function () {
        fillCarSale($this->car);
        completeStage('car_sale');

        $this->actingAs($this->user)
            ->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.stage', 'data_entry')
                ->where('drawer.report.0.status', 'done')
                ->where('drawer.completion', ['next' => 'inland', 'skipped' => []])
                ->has('drawer.history', 2)
                ->where('drawer.history.0.stage', 'car_sale')
                ->where('drawer.history.1.stage', 'data_entry')
                ->where('drawer.activity.0.type', 'stage')
                ->where('drawer.activity.0.user', $this->user->name)
                ->where('drawer.activity', fn ($entries) => collect($entries)->last()['type'] === 'created')
                ->where('drawer.fields.car_sale.0.lock', 'stage_done')
                ->where('drawer.fields.data_entry.1.lock', null));
    });

    it('moves the car on the Board', function () {
        fillCarSale($this->car);
        completeStage('car_sale');

        $this->actingAs($this->user)
            ->get(route('board'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('cars.0.stage', 'data_entry')
                ->where('cars.0.days', 0));
    });
});
