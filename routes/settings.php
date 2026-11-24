<?php

use App\Http\Controllers\Settings\LookupController;
use App\Http\Controllers\Settings\PreferencesController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TeamController;
use App\Http\Controllers\Settings\TeamInvitationController;
use App\Http\Controllers\Settings\TeamMemberController;
use App\Support\Lookups\LookupRegistry;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/appearance', [PreferencesController::class, 'edit'])->name('appearance.edit');
    Route::patch('settings/preferences', [PreferencesController::class, 'update'])
        ->middleware('throttle:60,1')
        ->name('preferences.update');

    // Reference lists (admins only; the manage-lookups gate).
    Route::get('settings/lists/{list?}', [LookupController::class, 'index'])
        ->whereIn('list', LookupRegistry::keys())
        ->name('lookups.index');
    Route::post('settings/lists/{list}', [LookupController::class, 'store'])
        ->whereIn('list', LookupRegistry::keys())
        ->name('lookups.store');
    Route::patch('settings/lists/{list}/{entry}', [LookupController::class, 'update'])
        ->whereIn('list', LookupRegistry::keys())
        ->whereNumber('entry')
        ->name('lookups.update');

    // Team access (admins only; enforced by InvitationPolicy and UserPolicy).
    Route::get('settings/team', [TeamController::class, 'index'])->name('team.index');
    Route::post('settings/team/invitations', [TeamInvitationController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('team.invitations.store');
    Route::post('settings/team/invitations/{invitation}/resend', [TeamInvitationController::class, 'resend'])
        ->middleware('throttle:20,1')
        ->name('team.invitations.resend');
    Route::delete('settings/team/invitations/{invitation}', [TeamInvitationController::class, 'destroy'])
        ->name('team.invitations.destroy');
    Route::post('settings/team/members/{user}/deactivate', [TeamMemberController::class, 'deactivate'])
        ->name('team.members.deactivate');
    Route::post('settings/team/members/{user}/reactivate', [TeamMemberController::class, 'reactivate'])
        ->name('team.members.reactivate');
});
