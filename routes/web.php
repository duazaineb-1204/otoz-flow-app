<?php

use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\CarController;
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

    // Add Car: the form's options (JSON, so it opens from any page) and create.
    Route::get('cars/create', [CarController::class, 'create'])->name('cars.create');
    Route::post('cars', [CarController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('cars.store');
});

require __DIR__.'/settings.php';
