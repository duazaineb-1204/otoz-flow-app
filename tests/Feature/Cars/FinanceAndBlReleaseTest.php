<?php

use App\Actions\Cars\CreateCar;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Make;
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
        'folder_no' => '26-971', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-7771234',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);
    $this->car->carSale()->updateOrCreate([], ['inspection_required' => 'no', 'accessories_required' => 'no']);
});

afterEach(fn () => Carbon::setTestNow());

/** Mark the stages before `$stage` done. */
function reach(Car $car, string $stage): void
{
    $order = ['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance', 'bl_release'];

    foreach (array_slice($order, 0, array_search($stage, $order, true)) as $done) {
        $car->completions()->create(['stage' => $done, 'completed_at' => now()]);
    }
}

function payByHand(array $data)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->post(route('cars.finance.payment', test()->car), $data);
}

function setStageField(string $stage, string $field, mixed $value)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->patch(route('cars.stages.update', ['car' => test()->car, 'stage' => $stage]), [
            'field' => $field, 'value' => $value,
        ]);
}

function stateRules(): StageRules
{
    return StageRules::for(CarStateBuilder::for(test()->car->fresh()));
}

describe('payment set by hand', function () {
    it('records Fully Paid as 100%, set by hand, with the reason', function () {
        reach($this->car, 'finance');

        payByHand(['status' => 'fully_paid', 'reason' => 'Bank transfer confirmed on call'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast', ['key' => 'payment.toast.saved', 'params' => ['folder' => '26-971']]);

        $finance = $this->car->finance()->sole();
        expect($finance->only('payment_status', 'payment_percentage', 'payment_source', 'payment_reason', 'payment_set_by'))->toBe([
            'payment_status' => 'fully_paid', 'payment_percentage' => 100, 'payment_source' => 'manual',
            'payment_reason' => 'Bank transfer confirmed on call', 'payment_set_by' => $this->user->id,
        ])->and($finance->payment_set_at)->not->toBeNull();

        expect(ActivityLog::where('type', 'payment')->sole()->only('field', 'old_value', 'new_value', 'message'))->toBe([
            'field' => 'finance.payment_status', 'old_value' => null, 'new_value' => 'fully_paid',
            'message' => 'Bank transfer confirmed on call',
        ]);
    });

    it('records Partially Paid with how much', function () {
        reach($this->car, 'finance');

        payByHand(['status' => 'partially_paid', 'reason' => 'Deposit only'])->assertSessionHasErrors('percentage');
        payByHand(['status' => 'partially_paid', 'percentage' => 40, 'reason' => 'Deposit only'])->assertSessionHasNoErrors();

        expect($this->car->finance()->sole()->only('payment_status', 'payment_percentage'))
            ->toBe(['payment_status' => 'partially_paid', 'payment_percentage' => 40])
            ->and(stateRules()->missing('finance'))->toContain('finance.payment_status');
    });

    it('always needs a reason', function () {
        reach($this->car, 'finance');

        payByHand(['status' => 'fully_paid'])->assertSessionHasErrors('reason');
        payByHand(['status' => 'fully_paid', 'reason' => '  '])->assertSessionHasErrors('reason');
        payByHand(['status' => 'not_paid', 'reason' => 'Undo'])->assertSessionHasErrors('status');

        expect($this->car->finance()->value('payment_status'))->toBeNull();
    });

    it('works only while the car is in Finance', function () {
        reach($this->car, 'forwarder');

        payByHand(['status' => 'fully_paid', 'reason' => 'Early'])->assertSessionHasErrors('payment');
        expect($this->car->finance()->value('payment_status'))->toBeNull();
    });

    it('is refused for closed cars', function () {
        reach($this->car, 'finance');
        $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();

        payByHand(['status' => 'fully_paid', 'reason' => 'x x x'])->assertForbidden();
    });

    it('cannot be changed through the field endpoint', function () {
        reach($this->car, 'finance');

        setStageField('finance', 'finance.payment_status', 'fully_paid')->assertSessionHasErrors('value');
        setStageField('finance', 'finance.payment_status', null)->assertSessionHasErrors(['value' => __('stage_locks.payment_by_hand')]);

        expect($this->car->finance()->value('payment_status'))->toBeNull();
    });

    it('opens BL Release once Fully Paid, and Finance can complete', function () {
        reach($this->car, 'finance');
        $this->car->finance()->updateOrCreate([], ['share_final_invoice' => true, 'send_docs_approval' => true]);

        expect(stateRules()->canComplete('finance'))->toBeFalse();

        payByHand(['status' => 'fully_paid', 'reason' => 'Paid in full']);

        expect(stateRules()->canComplete('finance'))->toBeTrue();

        $this->actingAs($this->user)->post(route('cars.stages.complete', ['car' => $this->car, 'stage' => 'finance']))
            ->assertSessionHasNoErrors();

        setStageField('bl_release', 'bl_release.bl_dispatch_method', 'email_whatsapp')->assertSessionHasNoErrors();
    });

    it('shows the drawer the payment, its source and reason, and offers Set by hand', function () {
        reach($this->car, 'finance');
        payByHand(['status' => 'partially_paid', 'percentage' => 60, 'reason' => 'Half wired']);

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.fields.finance', fn ($fields) => collect($fields)->firstWhere('key', 'finance.payment_status')['value']['percentage'] === 60
                    && collect($fields)->firstWhere('key', 'finance.payment_status')['value']['source'] === 'manual'
                    && collect($fields)->firstWhere('key', 'finance.payment_status')['value']['reason'] === 'Half wired'
                    && collect($fields)->firstWhere('key', 'finance.payment_status')['lock'] === 'payment_by_hand')
                ->where('drawer.activity.0.message', 'Half wired'));
    });
});

describe('BL Release', function () {
    beforeEach(function () {
        reach($this->car, 'bl_release');
        $this->car->finance()->updateOrCreate([], ['payment_status' => 'fully_paid']);
    });

    it('stays shut until Finance is Fully Paid', function () {
        $this->car->finance()->update(['payment_status' => 'partially_paid']);

        setStageField('bl_release', 'bl_release.bl_dispatch_method', 'courier')
            ->assertSessionHasErrors(['value' => __('stage_locks.not_fully_paid')]);
        expect(stateRules()->blockers('bl_release'))->toBe([StageRules::BLOCK_NOT_FULLY_PAID]);
    });

    it('needs the tracking ID before a courier BL is dispatched or delivered', function () {
        setStageField('bl_release', 'bl_release.bl_dispatch_method', 'courier')->assertSessionHasNoErrors();

        setStageField('bl_release', 'bl_release.bl_delivery_status', 'dispatched')
            ->assertSessionHasErrors(['value' => __('stage_checks.tracking_needed')]);

        setStageField('bl_release', 'bl_release.bl_courier_tracking_id', 'DHL 4412 9031')->assertSessionHasNoErrors();
        setStageField('bl_release', 'bl_release.bl_delivery_status', 'dispatched')->assertSessionHasNoErrors();

        // …and then it can't be cleared.
        setStageField('bl_release', 'bl_release.bl_courier_tracking_id', '')
            ->assertSessionHasErrors(['value' => __('stage_checks.tracking_needed')]);
        expect($this->car->blRelease->fresh()->bl_courier_tracking_id)->toBe('DHL 4412 9031');
    });

    it('refuses switching to courier once dispatched without a tracking ID', function () {
        setStageField('bl_release', 'bl_release.bl_dispatch_method', 'email_whatsapp');
        setStageField('bl_release', 'bl_release.bl_delivery_status', 'dispatched')->assertSessionHasNoErrors();

        setStageField('bl_release', 'bl_release.bl_dispatch_method', 'courier')->assertSessionHasErrors('value');
    });

    it('keeps Surrendered for the Surrender method', function () {
        setStageField('bl_release', 'bl_release.bl_dispatch_method', 'email_whatsapp');
        setStageField('bl_release', 'bl_release.bl_delivery_status', 'surrendered')
            ->assertSessionHasErrors(['value' => __('stage_checks.surrender_only')]);

        setStageField('bl_release', 'bl_release.bl_dispatch_method', 'surrender')->assertSessionHasNoErrors();
        setStageField('bl_release', 'bl_release.bl_delivery_status', 'dispatched')
            ->assertSessionHasErrors(['value' => __('stage_checks.not_for_surrender')]);
        setStageField('bl_release', 'bl_release.bl_delivery_status', 'surrendered')->assertSessionHasNoErrors();
    });

    it('skips Docs Dispatch on Surrender, going to Accessories or Completed', function () {
        $this->car->blRelease()->updateOrCreate([], ['bl_dispatch_method' => 'surrender', 'bl_delivery_status' => 'surrendered']);

        expect(stateRules()->nextAfter('bl_release'))->toBe('completed')
            ->and(stateRules()->skippedAfter('bl_release'))->toContain('docs_dispatch');

        $this->car->carSale->update(['accessories_required' => 'yes']);
        expect(stateRules()->nextAfter('bl_release'))->toBe('accessories');

        $this->car->blRelease->update(['bl_dispatch_method' => 'courier']);
        expect(stateRules()->nextAfter('bl_release'))->toBe('docs_dispatch');
    });

    it('refuses a dispatch date in the future', function () {
        setStageField('bl_release', 'bl_release.dispatch_date', '2026-11-21')
            ->assertSessionHasErrors(['value' => __('stage_dates.not_future')]);
    });
});

describe('Forwarder dates', function () {
    beforeEach(fn () => reach($this->car, 'forwarder'));

    it('keeps the ETA after the ETD', function () {
        setStageField('forwarder', 'forwarder.etd', '2026-12-05')->assertSessionHasNoErrors();

        setStageField('forwarder', 'forwarder.eta', '2026-12-01')
            ->assertSessionHasErrors(['value' => __('stage_dates.after', ['other' => 'ETD'])]);
        setStageField('forwarder', 'forwarder.eta', '2027-01-10')->assertSessionHasNoErrors();

        setStageField('forwarder', 'forwarder.etd', '2027-01-11')
            ->assertSessionHasErrors(['value' => __('stage_dates.before', ['other' => 'ETA'])]);
    });

    it('allows a future ETD but not a future BL copy issue date', function () {
        setStageField('forwarder', 'forwarder.etd', '2026-12-20')->assertSessionHasNoErrors();
        setStageField('forwarder', 'forwarder.bl_copy_issue_date', '2026-11-21')->assertSessionHasErrors('value');
    });
});
