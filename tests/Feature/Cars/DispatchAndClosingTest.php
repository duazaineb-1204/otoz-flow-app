<?php

use App\Actions\Cars\CreateCar;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Dealer;
use App\Models\DocumentDispatch;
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
        'folder_no' => '26-981', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-8881234',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
        'dealer_id' => Dealer::factory()->create(['name' => 'Karachi Motors'])->id,
    ], $this->user);
    $this->car->carSale()->updateOrCreate([], ['inspection_required' => 'no', 'accessories_required' => 'no']);
});

afterEach(fn () => Carbon::setTestNow());

/** Mark every stage before `$stage` done (with a dispatch method that keeps Docs Dispatch). */
function doneUpTo(Car $car, string $stage): void
{
    $car->blRelease()->updateOrCreate([], ['bl_dispatch_method' => 'courier']);
    $order = ['car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance', 'bl_release', 'docs_dispatch', 'accessories', 'completed'];

    foreach (array_slice($order, 0, array_search($stage, $order, true)) as $done) {
        $car->completions()->create(['stage' => $done, 'completed_at' => now()]);
    }
}

function recordDispatch(array $data)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->post(route('cars.dispatches.store', test()->car), [
            'documents' => ['export_certificate', 'original_bl'], 'method' => 'courier',
            'tracking_no' => 'DHL 4412 9031', 'sent_to' => 'Karachi Motors', 'dispatched_on' => '2026-11-20',
            ...$data,
        ]);
}

function answerReceipt(DocumentDispatch $dispatch, bool $received, ?Car $car = null)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->post(route('cars.dispatches.receipt', ['car' => $car ?? test()->car, 'dispatch' => $dispatch]), ['received' => $received]);
}

function closingRules(): StageRules
{
    return StageRules::for(CarStateBuilder::for(test()->car->fresh()));
}

describe('recording a dispatch', function () {
    it('saves the papers, courier tracking and the day to ask about receipt', function () {
        doneUpTo($this->car, 'docs_dispatch');

        recordDispatch([])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast', ['key' => 'dispatch.toast.sent', 'params' => ['folder' => '26-981']]);

        $dispatch = DocumentDispatch::sole();
        expect($dispatch->only('documents', 'method', 'tracking_no', 'sent_to', 'receipt_status', 'dispatched_by'))->toBe([
            'documents' => ['export_certificate', 'original_bl'], 'method' => 'courier', 'tracking_no' => 'DHL 4412 9031',
            'sent_to' => 'Karachi Motors', 'receipt_status' => 'pending', 'dispatched_by' => $this->user->id,
        ])
            ->and($dispatch->dispatched_on->toDateString())->toBe('2026-11-20')
            ->and($dispatch->expected_by->toDateString())->toBe('2026-11-25')
            ->and(ActivityLog::where('type', 'dispatch')->sole()->only('field', 'new_value', 'message'))
            ->toBe(['field' => 'dispatch.sent', 'new_value' => 'courier', 'message' => 'export_certificate, original_bl']);
    });

    it('completes Docs Dispatch once the EC and BL have gone (and the IC when inspected)', function () {
        doneUpTo($this->car, 'docs_dispatch');
        expect(closingRules()->missing('docs_dispatch'))
            ->toBe(['dispatch.export_certificate', 'dispatch.original_bl', 'dispatch.tracking_no']);

        recordDispatch(['documents' => ['export_certificate']]);
        expect(closingRules()->missing('docs_dispatch'))->toBe(['dispatch.original_bl']);

        recordDispatch(['documents' => ['original_bl', 'english_ec'], 'method' => 'email_whatsapp', 'tracking_no' => null]);
        expect(closingRules()->canComplete('docs_dispatch'))->toBeTrue();

        $this->car->carSale->update(['inspection_required' => 'yes']);
        $this->car->inspection()->updateOrCreate([], ['apply_inspection' => true]);
        expect(closingRules()->missing('docs_dispatch'))->toBe(['dispatch.inspection_certificate']);
    });

    it('needs a tracking number for a courier, at least one paper, and no future date', function () {
        doneUpTo($this->car, 'docs_dispatch');

        recordDispatch(['tracking_no' => ''])->assertSessionHasErrors(['tracking_no' => __('stage_checks.tracking_needed')]);
        recordDispatch(['documents' => []])->assertSessionHasErrors('documents');
        recordDispatch(['documents' => ['passport']])->assertSessionHasErrors('documents.0');
        recordDispatch(['dispatched_on' => '2026-11-21'])->assertSessionHasErrors('dispatched_on');

        expect(DocumentDispatch::count())->toBe(0);
    });

    it('works only while the car is in Docs Dispatch', function () {
        doneUpTo($this->car, 'bl_release');

        recordDispatch([])->assertSessionHasErrors('dispatch');
        expect(DocumentDispatch::count())->toBe(0);
    });
});

describe('receipt', function () {
    beforeEach(function () {
        doneUpTo($this->car, 'docs_dispatch');
        recordDispatch([]);
        $this->dispatch = DocumentDispatch::sole();
    });

    it('records that it arrived', function () {
        answerReceipt($this->dispatch, true)->assertSessionHas('toast.key', 'dispatch.toast.received');

        $dispatch = $this->dispatch->fresh();
        expect($dispatch->receipt_status)->toBe('received')
            ->and($dispatch->receipt_confirmed_at)->not->toBeNull()
            ->and($dispatch->confirmed_by)->toBe($this->user->id);
    });

    it('follows up for another 5 days when it did not arrive, and can still arrive later', function () {
        Carbon::setTestNow(Carbon::parse('2026-11-26 10:00', 'Asia/Tokyo'));

        answerReceipt($this->dispatch, false)->assertSessionHasNoErrors();
        expect($this->dispatch->fresh()->only('receipt_status'))->toBe(['receipt_status' => 'not_received'])
            ->and($this->dispatch->fresh()->expected_by->toDateString())->toBe('2026-12-01');

        answerReceipt($this->dispatch, true)->assertSessionHasNoErrors();
        expect($this->dispatch->fresh()->receipt_status)->toBe('received');
    });

    it('is answered once received', function () {
        answerReceipt($this->dispatch, true);

        answerReceipt($this->dispatch, false)->assertSessionHasErrors('receipt');
        expect($this->dispatch->fresh()->receipt_status)->toBe('received');
    });

    it('can be answered after Docs Dispatch is completed', function () {
        $this->car->completions()->create(['stage' => 'docs_dispatch', 'completed_at' => now()]);

        answerReceipt($this->dispatch, true)->assertSessionHasNoErrors();
    });

    it('only for this car’s dispatches', function () {
        $other = Car::factory()->create();

        answerReceipt($this->dispatch, true, $other)->assertNotFound();
    });

    it('logs the receipt with its papers', function () {
        answerReceipt($this->dispatch, false);

        expect(ActivityLog::where('field', 'dispatch.receipt')->sole()->only('new_value', 'message'))
            ->toBe(['new_value' => 'not_received', 'message' => 'export_certificate, original_bl']);
    });
});

describe('what the drawer gets', function () {
    it('gives the records, the required papers and what they add up to', function () {
        doneUpTo($this->car, 'docs_dispatch');
        recordDispatch(['documents' => ['export_certificate']]);

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.dispatch.required', ['export_certificate' => true, 'original_bl' => false])
                ->where('drawer.dispatch.choices', ['export_certificate', 'english_ec', 'original_bl'])
                ->where('drawer.dispatch.records.0.receipt', 'pending')
                ->where('drawer.dispatch.records.0.expectedBy', '2026-11-25')
                ->where('drawer.dispatch.sentTo', 'Karachi Motors')
                ->where('drawer.dispatch.delivered', false)
                ->where('drawer.dispatch.defaultSentTo', 'Karachi Motors'));
    });

    it('gives nothing when Docs Dispatch is skipped (Surrender)', function () {
        $this->car->blRelease()->updateOrCreate([], ['bl_dispatch_method' => 'surrender']);

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page->where('drawer.dispatch', null));
    });
});

describe('Accessories and Completed', function () {
    it('needs date, tracking and cost only when accessories are sent', function () {
        $this->car->carSale->update(['accessories_required' => 'yes']);
        doneUpTo($this->car, 'accessories');
        $this->car->accessoriesStage()->updateOrCreate([], ['acc_required' => false]);

        expect(closingRules()->canComplete('accessories'))->toBeTrue();

        $this->car->accessoriesStage->update(['acc_required' => true]);
        expect(closingRules()->missing('accessories'))
            ->toBe(['accessories.dispatch_date', 'accessories.tracking_no', 'accessories.cost']);
    });

    it('needs the recycle payment actually received to complete', function () {
        doneUpTo($this->car, 'completed');
        $this->car->closing()->updateOrCreate([], [
            'recycle_fee' => 9800, 'recycle_fee_currency' => 'JPY', 'recycle_app_date' => '2026-11-18',
            'recycle_payment_received' => 'pending',
        ]);

        expect(closingRules()->missing('completed'))->toBe(['completed.recycle_payment_received']);

        $this->car->closing->update(['recycle_payment_received' => 'received']);
        expect(closingRules()->canComplete('completed'))->toBeTrue();
    });

    it('refuses future dates for the accessories dispatch and recycle application', function () {
        doneUpTo($this->car, 'completed');

        $this->actingAs($this->user)
            ->patch(route('cars.stages.update', ['car' => $this->car, 'stage' => 'completed']), [
                'field' => 'completed.recycle_app_date', 'value' => '2026-11-21',
            ])
            ->assertSessionHasErrors(['value' => __('stage_dates.not_future')]);
    });
});
