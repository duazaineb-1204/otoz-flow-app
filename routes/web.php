<?php

use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\CarController;
use App\Http\Controllers\InlandController;
use App\Http\Controllers\StageFieldController;
use App\Services\Flow\StageFields;
use App\Support\StageCatalog;
use Illuminate\Support\Facades\Route;

// No public landing page: signed-in users go to the dashboard, others to login.
Route::redirect('/', '/dashboard')->name('home');

// Invite-only sign-up (there is no open registration).
Route::middleware('guest')->group(function () {
    Route::get('invite/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invite/{token}', [InvitationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('invitation.accept');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('board', [BoardController::class, 'index'])->name('board');

    // Add Car: the form's options (JSON, so it opens from any page) and create.
    Route::get('cars/create', [CarController::class, 'create'])->name('cars.create');
    Route::post('cars', [CarController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('cars.store');

    // The car drawer opens on any page with ?car=<id> (shared prop `drawer`).
    Route::patch('cars/{car}/identity', [CarController::class, 'updateIdentity'])->name('cars.identity');

    // One stage field at a time: { field, value } (StageFields).
    Route::patch('cars/{car}/stages/{stage}', [StageFieldController::class, 'update'])
        ->whereIn('stage', array_keys(StageFields::definitions()))
        ->middleware('throttle:120,1')
        ->name('cars.stages.update');
    Route::post('cars/{car}/stages/{stage}/complete', [StageFieldController::class, 'complete'])
        ->whereIn('stage', StageCatalog::keys())
        ->middleware('throttle:30,1')
        ->name('cars.stages.complete');

    // Inland request panel: send (or another company), reply, arrival at the yard.
    Route::middleware('throttle:30,1')->prefix('cars/{car}/inland')->name('cars.inland.')->group(function () {
        Route::post('request', [InlandController::class, 'send'])->name('send');
        Route::post('reply', [InlandController::class, 'reply'])->name('reply');
        Route::post('arrival', [InlandController::class, 'arrival'])->name('arrival');
    });
});

require __DIR__.'/settings.php';
