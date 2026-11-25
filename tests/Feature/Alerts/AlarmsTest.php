<?php

use App\Actions\Cars\CreateCar;
use App\Models\Alarm;
use App\Models\Car;
use App\Models\Document;
use App\Models\Make;
use App\Models\Task;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Services\Flow\AlarmEngine;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-997', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-19',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-9971234',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);
});

afterEach(fn () => Carbon::setTestNow());

/** @return list<string> alert types each user got, in order */
function alertTypes(User $user): array
{
    return $user->notifications()->oldest()->get()->pluck('data.type')->all();
}

it('alerts everyone once per milestone, and resolves when fixed', function () {
    expect(AlarmEngine::process())->toBe(2);

    expect(alertTypes($this->user))->toBe(['auction_sheet_missing', 'auction_invoice_missing'])
        ->and(alertTypes($this->other))->toBe(['auction_sheet_missing', 'auction_invoice_missing']);

    // Again: nothing new.
    expect(AlarmEngine::process())->toBe(0);

    Document::factory()->for($this->car)->type('auction_sheet')->create();
    AlarmEngine::process();

    expect(Alarm::where('key', "car:{$this->car->id}:auction_sheet_missing")->value('status'))->toBe('resolved');
});

it('waits for the deadline: 12 h after purchase for the auction sheet', function () {
    $this->car->forceFill(['purchase_date' => '2026-11-20'])->save();

    AlarmEngine::process(Carbon::parse('2026-11-20 11:00', 'Asia/Tokyo'));
    expect(alertTypes($this->user))->toBe([]);

    AlarmEngine::process(Carbon::parse('2026-11-20 12:00', 'Asia/Tokyo'));
    expect(alertTypes($this->user))->toBe(['auction_sheet_missing']);
});

it('warns about an expiring certificate at each reminder day', function () {
    Document::factory()->for($this->car)->type('auction_sheet')->create();
    Document::factory()->for($this->car)->type('auction_invoice')->create(['sha256' => str_repeat('b', 64)]);
    $this->car->carSale->update(['auction_payment' => 'invoice_paid']);
    $this->car->exportCert()->updateOrCreate([], ['ec_expiry_date' => '2026-11-26']);

    AlarmEngine::process();
    Carbon::setTestNow(Carbon::parse('2026-11-21 10:00', 'Asia/Tokyo'));
    AlarmEngine::process();
    Carbon::setTestNow(Carbon::parse('2026-11-22 10:00', 'Asia/Tokyo'));
    AlarmEngine::process();

    $sent = Alarm::where('key', "car:{$this->car->id}:ec_expiry")->value('sent');
    expect($sent)->toBe(['7', '5']);
});

it('cancels the alarms of a car that closed', function () {
    AlarmEngine::process();
    $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();

    AlarmEngine::process();

    expect(Alarm::where('car_id', $this->car->id)->pluck('status')->unique()->all())->toBe(['cancelled']);
});

it('reminds a task’s open assignees before the deadline', function () {
    Car::query()->delete();
    $task = Task::query()->create([
        'title' => 'Call', 'type' => 'call', 'assigned_by' => $this->user->id, 'completion_rule' => 'any',
        'due_on' => '2026-11-22', 'status' => 'open',
    ]);
    $task->assignees()->create(['user_id' => $this->other->id, 'status' => 'pending']);

    AlarmEngine::process();

    expect(alertTypes($this->other))->toBe(['task_deadline'])
        ->and(alertTypes($this->user))->toBe([]);
});

it('respects each person’s alert settings, and emails critical alerts', function () {
    Notification::fake();
    $this->other->forceFill(['alert_preferences' => ['critical' => false, 'mentions' => true, 'success' => true]])->save();
    foreach (['car_sale', 'data_entry', 'inland'] as $stage) {
        $this->car->completions()->create(['stage' => $stage, 'completed_at' => now()]);
    }

    AlarmEngine::process();

    Notification::assertSentTo($this->user, FlowAlert::class, fn (FlowAlert $n, array $channels) => $n->type === 'important_documents' && $channels === ['database', 'mail']);
    Notification::assertNotSentTo($this->other, FlowAlert::class);
});

it('alerts the people mentioned and the task assignees at once', function () {
    $this->actingAs($this->user)->post(route('cars.comments.store', $this->car), ['body' => "@{$this->other->name} please check"]);
    $this->actingAs($this->user)->post(route('tasks.store'), [
        'title' => 'Send EC', 'type' => 'call', 'completion_rule' => 'any', 'due_on' => '2026-11-25', 'assignees' => [$this->other->id],
    ]);

    expect(alertTypes($this->other))->toBe(['mention', 'task_assigned'])
        ->and(alertTypes($this->user))->toBe([]);
});

it('shows the Alerts page, marks read, and saves alert settings', function () {
    AlarmEngine::process();
    $first = $this->user->notifications()->first();

    $this->actingAs($this->user)->get(route('alerts'))
        ->assertInertia(fn (Assert $page) => $page->component('alerts/Index')->has('alerts', 2)->where('auth.unreadAlerts', 2));

    $this->actingAs($this->user)->post(route('alerts.read', $first->id));
    expect($this->user->unreadNotifications()->count())->toBe(1);

    $this->actingAs($this->user)->post(route('alerts.read-all'));
    expect($this->user->unreadNotifications()->count())->toBe(0);

    $this->actingAs($this->user)->patch(route('alerts.settings.update'), ['critical' => false, 'mentions' => true, 'success' => false])
        ->assertSessionHasNoErrors();
    expect($this->user->fresh()->alert_preferences)->toBe(['critical' => false, 'mentions' => true, 'success' => false]);
});

it('runs every 15 minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'flow:process-alarms'));

    expect($event?->expression)->toBe('*/15 * * * *');
});
