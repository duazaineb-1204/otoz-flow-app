<?php

use App\Models\Alarm;
use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('answers about a car found by its folder number, with the lookup trail', function () {
    $user = User::factory()->create();
    $car = Car::factory()->create(['folder_no' => 'F-2041']);
    Alarm::query()->create(['key' => 'k1', 'car_id' => $car->id, 'type' => 'yard_photos', 'status' => Alarm::TRIGGERED]);

    $this->actingAs($user)->postJson(route('copilot.ask'), ['question' => 'Where is F-2041?'])
        ->assertOk()
        ->assertJsonPath('key', 'car')
        ->assertJsonPath('carId', $car->id)
        ->assertJsonPath('params.alarms', 1)
        ->assertJsonPath('trail', ['car', 'stage', 'alarms']);

    $this->actingAs($user)->postJson(route('copilot.ask'), ['question' => 'Which cars are stuck?'])
        ->assertJsonPath('key', 'stuck')->assertJsonPath('params.cars', 'F-2041');

    $this->actingAs($user)->postJson(route('copilot.ask'), ['question' => 'hello'])
        ->assertJsonPath('key', 'unknown');
});

it('stores Helpful / Not helpful votes', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('copilot.feedback'), ['question' => 'x', 'answer' => 'unpaid', 'helpful' => false])
        ->assertOk();

    expect(DB::table('copilot_feedback')->where('user_id', $user->id)->value('helpful'))->toBeFalsy();
    $this->actingAs($user)->get(route('copilot'))->assertOk();
});
