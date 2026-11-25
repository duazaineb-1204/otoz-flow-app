<?php

use App\Models\Car;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows the summary, my tasks, waiting tasks, late cars and cars leaving port', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $me = User::factory()->create();
    $other = User::factory()->create();

    $late = Car::factory()->create(['stage_entered_at' => now()->subDays(20), 'owner_id' => $me->id]);
    $leaving = Car::factory()->create();
    $leaving->forwarder()->updateOrCreate([], ['vessel_name' => 'MV Ocean Star', 'etd' => '2026-11-23']);

    $mine = Task::query()->create(['title' => 'For me', 'type' => 'call', 'assigned_by' => $other->id, 'completion_rule' => 'any', 'due_on' => '2026-11-20', 'status' => 'open']);
    $mine->assignees()->create(['user_id' => $me->id, 'status' => 'pending']);
    $asked = Task::query()->create(['title' => 'Asked by me', 'type' => 'call', 'assigned_by' => $me->id, 'completion_rule' => 'any', 'due_on' => '2026-11-22', 'status' => 'open']);
    $asked->assignees()->create(['user_id' => $other->id, 'status' => 'pending']);

    $this->actingAs($me)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('summary.cars', 2)
            ->where('summary.late', 1)
            ->where('summary.intercom', 1)
            ->where('summary.waiting', 1)
            ->where('needsYou.0.id', $late->id)
            ->where('myTasks.0.title', 'For me')
            ->where('waiting.0.title', 'Asked by me')
            ->where('leaving.0.vessel', 'MV Ocean Star'));

    Carbon::setTestNow();
});
