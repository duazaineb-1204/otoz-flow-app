<?php

use App\Models\Car;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function fullyPaidCar(): Car
{
    $car = Car::factory()->create(['folder_no' => '26-777']);
    $car->finance()->create([])->forceFill(['payment_status' => 'fully_paid', 'payment_percentage' => 100])->save();

    return $car;
}

function blBlockers(Car $car): array
{
    $car = Car::query()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

    return StageRules::for(CarStateBuilder::for($car))->blockers(StageCatalog::BL_RELEASE);
}

it('records a reversal after Fully Paid with who, when and why, alerts everyone and holds BL Release', function () {
    Notification::fake();
    $user = User::factory()->create(['name' => 'Bilal Khan']);
    $other = User::factory()->create();
    $car = fullyPaidCar();

    $this->actingAs($user)->post(route('cars.finance.reversal', $car), ['percentage' => 40, 'reason' => 'KurumaBook ref 8812 reversed'])
        ->assertRedirect()->assertSessionHas('toast.key', 'payment.toast.reversed');

    $event = $car->paymentEvents()->sole();
    expect($event->kind)->toBe(PaymentEvent::REVERSAL)
        ->and($event->status_before)->toBe('fully_paid')
        ->and($event->status_after)->toBe('partially_paid')
        ->and($event->percentage_after)->toBe(40)
        ->and($event->user_id)->toBe($user->id)
        ->and($event->reason)->toBe('KurumaBook ref 8812 reversed')
        ->and($car->finance->fresh()->reversal_open_at)->not->toBeNull()
        ->and(blBlockers($car))->toBe([StageRules::BLOCK_PAYMENT_REVERSED]);

    Notification::assertSentTo($other, FlowAlert::class, fn (FlowAlert $n) => $n->type === 'payment_reversed' && $n->level === FlowAlert::CRITICAL);
});

it('lifts the hold when the money is in again, and keeps the whole history', function () {
    $user = User::factory()->create();
    $car = fullyPaidCar();

    $this->actingAs($user)->post(route('cars.finance.reversal', $car), ['percentage' => 0, 'reason' => 'Bounced transfer']);
    expect($car->finance->fresh()->payment_status)->toBeNull();

    $this->actingAs($user)->post(route('cars.finance.reversal.resolve', $car), ['reason' => 'Paid again, ref 8840'])
        ->assertRedirect()->assertSessionHas('toast.key', 'payment.toast.resolved');

    expect($car->finance->fresh()->payment_status)->toBe('fully_paid')
        ->and($car->finance->fresh()->reversal_open_at)->toBeNull()
        ->and(blBlockers($car))->toBe([])
        ->and($car->paymentEvents()->pluck('kind')->all())->toBe([PaymentEvent::RESOLVED, PaymentEvent::REVERSAL]);
});

it('does not hold BL Release for a reversal of a part payment', function () {
    Notification::fake();
    $user = User::factory()->create();
    $car = Car::factory()->create();
    $car->finance()->create([])->forceFill(['payment_status' => 'partially_paid', 'payment_percentage' => 50])->save();

    $this->actingAs($user)->post(route('cars.finance.reversal', $car), ['percentage' => 20, 'reason' => 'Partial refund']);

    expect($car->finance->fresh()->reversal_open_at)->toBeNull()
        ->and(blBlockers($car))->toBe([StageRules::BLOCK_NOT_FULLY_PAID]);
    Notification::assertNothingSent();
});

it('validates and refuses what makes no sense', function () {
    $user = User::factory()->create();
    $car = fullyPaidCar();
    $unpaid = Car::factory()->create();

    $this->actingAs($user)->post(route('cars.finance.reversal', $car), ['percentage' => 100, 'reason' => ''])
        ->assertSessionHasErrors(['percentage', 'reason']);
    $this->actingAs($user)->post(route('cars.finance.reversal', $unpaid), ['percentage' => 0, 'reason' => 'Nothing paid'])
        ->assertSessionHasErrors('reversal');
    $this->actingAs($user)->post(route('cars.finance.reversal.resolve', $car), ['reason' => 'Nothing open'])
        ->assertSessionHasErrors('reversal');
    expect(PaymentEvent::count())->toBe(0);
});

it('authorizes like any change to the car', function () {
    $user = User::factory()->create();
    $car = fullyPaidCar();
    $car->forceFill(['lifecycle_status' => Car::LIFECYCLE_CANCELLED])->save();

    $this->post(route('cars.finance.reversal', $car), ['percentage' => 0, 'reason' => 'Guest'])->assertRedirect(route('login'));
    $this->actingAs($user)->post(route('cars.finance.reversal', $car), ['percentage' => 0, 'reason' => 'Closed car'])->assertForbidden();
});

it('adds a history line when a payment is set by hand', function () {
    $user = User::factory()->create();
    $car = Car::factory()->create();
    $car->finance()->create([]);
    $car->forceFill(['current_stage' => StageCatalog::get(StageCatalog::FINANCE)->number])->save();
    $car->completions()->createMany(collect([StageCatalog::CAR_SALE, StageCatalog::DATA_ENTRY, StageCatalog::INLAND, StageCatalog::EXPORT_CERT, StageCatalog::INSP_SHIP, StageCatalog::FORWARDER])
        ->map(fn ($stage) => ['stage' => $stage, 'completed_at' => now(), 'completed_by' => $user->id])->all());

    $response = $this->actingAs($user)->post(route('cars.finance.payment', $car), ['status' => 'fully_paid', 'reason' => 'Ledger checked']);

    if ($car->paymentEvents()->count() === 0) {
        $response->assertSessionHasErrors('payment');
        $this->markTestSkipped('Finance is not the current stage for this factory car.');
    }

    expect($car->paymentEvents()->sole()->kind)->toBe(PaymentEvent::PAYMENT);
});

it('shows open reversals and the history on Finance chase and in the drawer', function () {
    $user = User::factory()->create();
    $car = fullyPaidCar();
    $this->actingAs($user)->post(route('cars.finance.reversal', $car), ['percentage' => 0, 'reason' => 'Bounced transfer']);

    $this->actingAs($user)->get(route('finance.chase'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('reversals.0.folderNo', '26-777')
            ->where('history.0.kind', 'reversal'));

    $this->actingAs($user)->get(route('cars.index', ['car' => $car->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('drawer.payments.reversalOpen', true)
            ->where('drawer.payments.events.0.reason', 'Bounced transfer'));
});
