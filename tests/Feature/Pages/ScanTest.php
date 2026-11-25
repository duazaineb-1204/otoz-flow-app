<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows Scan & Fill with the manual driver and the car’s saved values', function () {
    $user = User::factory()->create();
    $car = Car::factory()->create(['lot_no' => '40211']);

    $this->actingAs($user)->get(route('scan', ['car' => $car->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('scan/Index')
            ->where('driver', 'manual')
            ->where('car.id', $car->id)
            ->where('saved', fn ($saved) => $saved['car.lot_no']['value'] === '40211'));
});

it('reads nothing with the manual driver, and checks the upload', function () {
    $user = User::factory()->create();
    $pdf = UploadedFile::fake()->createWithContent('ec.pdf', "%PDF-1.4\nx");

    $this->actingAs($user)->postJson(route('scan.read'), ['type' => 'export_certificate', 'file' => $pdf])
        ->assertOk()->assertExactJson(['values' => []]);

    $this->actingAs($user)->postJson(route('scan.read'), ['type' => 'passport', 'file' => $pdf])
        ->assertUnprocessable();
});
