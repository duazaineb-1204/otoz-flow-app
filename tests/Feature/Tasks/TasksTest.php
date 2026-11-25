<?php

use App\Models\Car;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $this->boss = User::factory()->create(['name' => 'Umar Khan']);
    $this->aiko = User::factory()->create(['name' => 'Aiko Sato']);
    $this->ken = User::factory()->create(['name' => 'Ken Ito']);
    $this->car = Car::factory()->create();
});

afterEach(fn () => Carbon::setTestNow());

function newTask(array $data = [], ?User $as = null)
{
    return test()->actingAs($as ?? test()->boss)->post(route('tasks.store'), [
        'title' => 'Call customer about payment', 'type' => 'call', 'car_id' => test()->car->id,
        'completion_rule' => 'any', 'due_on' => '2026-11-22', 'assignees' => [test()->aiko->id], ...$data,
    ]);
}

it('creates a task with its number, assignees and trail', function () {
    newTask(['assignees' => [test()->aiko->id, test()->ken->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', ['key' => 'tasks.toast.created', 'params' => ['number' => 'MCT-0001']]);

    $task = Task::sole();
    expect($task->only('title', 'type', 'status', 'assigned_by', 'completion_rule'))->toBe([
        'title' => 'Call customer about payment', 'type' => 'call', 'status' => 'open',
        'assigned_by' => $this->boss->id, 'completion_rule' => 'any',
    ])
        ->and($task->assignees()->pluck('status', 'user_id')->all())->toBe([$this->aiko->id => 'pending', $this->ken->id => 'pending'])
        ->and($task->events()->pluck('event')->all())->toBe(['created']);
});

it('needs a deadline not in the past and at least one active assignee', function () {
    newTask(['due_on' => '2026-11-19'])->assertSessionHasErrors('due_on');
    newTask(['assignees' => []])->assertSessionHasErrors('assignees');
    $this->ken->forceFill(['deactivated_at' => now()])->save();
    newTask(['assignees' => [$this->ken->id]])->assertSessionHasErrors('assignees.0');
    newTask(['type' => 'fax'])->assertSessionHasErrors('type');

    expect(Task::count())->toBe(0);
});

it('needs received before complete, and completes on any assignee', function () {
    newTask(['assignees' => [$this->aiko->id, $this->ken->id]]);
    $task = Task::sole();

    $this->actingAs($this->aiko)->post(route('tasks.complete', $task))->assertSessionHasErrors('task');
    $this->actingAs($this->aiko)->post(route('tasks.receive', $task))->assertSessionHasNoErrors();
    $this->actingAs($this->aiko)->post(route('tasks.receive', $task))->assertSessionHasErrors('task');
    $this->actingAs($this->aiko)->post(route('tasks.complete', $task), ['note' => 'Customer paid'])->assertSessionHasNoErrors();

    expect($task->fresh()->status)->toBe('completed')
        ->and($task->assignees()->where('user_id', $this->aiko->id)->value('note'))->toBe('Customer paid');
});

it('waits for every assignee when the rule is every', function () {
    newTask(['completion_rule' => 'every', 'assignees' => [$this->aiko->id, $this->ken->id]]);
    $task = Task::sole();

    foreach ([$this->aiko, $this->ken] as $i => $user) {
        $this->actingAs($user)->post(route('tasks.receive', $task));
        $this->actingAs($user)->post(route('tasks.complete', $task));
        expect($task->fresh()->status)->toBe($i === 0 ? 'open' : 'completed');
    }
});

it('lets only assignees act, and only the creator change or delete', function () {
    newTask();
    $task = Task::sole();

    $this->actingAs($this->ken)->post(route('tasks.receive', $task))->assertSessionHasErrors('task');
    $this->actingAs($this->aiko)->patch(route('tasks.update', $task), ['due_on' => '2026-11-30'])->assertForbidden();
    $this->actingAs($this->aiko)->delete(route('tasks.destroy', $task))->assertForbidden();

    $this->actingAs($this->boss)->patch(route('tasks.update', $task), ['due_on' => '2026-11-30', 'assignees' => [$this->ken->id]])
        ->assertSessionHasNoErrors();
    expect($task->fresh()->due_on->toDateString())->toBe('2026-11-30')
        ->and($task->assignees()->pluck('user_id')->all())->toBe([$this->ken->id]);

    $this->actingAs($this->boss)->delete(route('tasks.destroy', $task))->assertSessionHas('toast.key', 'tasks.toast.deleted');
    expect(Task::count())->toBe(0);
});

it('completes a document task when that document is uploaded', function () {
    Storage::fake('local');
    newTask(['type' => 'document', 'required_document_type' => 'export_certificate', 'title' => 'Send the EC']);

    $this->actingAs($this->ken)->post(route('cars.documents.store', $this->car), [
        'type' => 'export_certificate', 'files' => [UploadedFile::fake()->createWithContent('ec.pdf', "%PDF-1.4\nx")],
    ])->assertSessionHasNoErrors();

    $task = Task::sole();
    expect($task->status)->toBe('completed')
        ->and($task->events()->pluck('event')->all())->toBe(['created', 'document_uploaded']);
});

it('shows the Intercom page and the dialog options', function () {
    newTask();

    $this->actingAs($this->aiko)->get(route('intercom'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('intercom/Index')
            ->where('tasks.0.number', 'MCT-0001')
            ->where('tasks.0.assignees.0.name', 'Aiko Sato')
            ->where('tasks.0.car.id', $this->car->id));

    $this->actingAs($this->aiko)->getJson(route('tasks.options'))
        ->assertOk()
        ->assertJsonPath('types.0', 'call')
        ->assertJsonCount(3, 'people');
});
