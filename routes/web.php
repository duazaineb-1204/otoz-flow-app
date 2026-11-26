<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\CarController;
use App\Http\Controllers\CarsController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CopilotController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FinanceChaseController;
use App\Http\Controllers\InlandController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\LifecycleController;
use App\Http\Controllers\MessagesController;
use App\Http\Controllers\OutcomesController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReopenController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ShipmentsController;
use App\Http\Controllers\StageFieldController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamPageController;
use App\Http\Controllers\TodayController;
use App\Services\Flow\StageFields;
use App\Support\StageCatalog;
use Illuminate\Support\Facades\Route;

// No public landing page: signed-in users go to the dashboard, others to login.
Route::redirect('/', '/dashboard')->name('home');

// Liveness probe for load balancers and uptime checks (public, no throttle).
Route::get('health', fn () => response()->json(['status' => 'ok']))->name('health');

// Invite-only sign-up (there is no open registration).
Route::middleware('guest')->group(function () {
    Route::get('invite/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invite/{token}', [InvitationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('invitation.accept');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [TodayController::class, 'index'])->name('dashboard');

    Route::get('board', [BoardController::class, 'index'])->name('board');
    Route::get('cars', [CarsController::class, 'index'])->name('cars.index');
    Route::get('finance-chase', [FinanceChaseController::class, 'index'])->name('finance.chase');
    Route::get('shipments', [ShipmentsController::class, 'index'])->name('shipments');
    Route::get('outcomes', [OutcomesController::class, 'index'])->name('outcomes');
    Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics');
    Route::get('team', [TeamPageController::class, 'index'])->name('team');
    Route::get('copilot', [CopilotController::class, 'index'])->name('copilot');
    Route::post('copilot/ask', [CopilotController::class, 'ask'])->middleware('throttle:30,1')->name('copilot.ask');
    Route::post('copilot/feedback', [CopilotController::class, 'feedback'])->middleware('throttle:30,1')->name('copilot.feedback');
    Route::get('messages/{channel?}', [MessagesController::class, 'index'])->name('messages');
    Route::post('messages/{channel}', [MessagesController::class, 'store'])->middleware('throttle:60,1')->name('messages.store');
    Route::post('messages/direct/{person}', [MessagesController::class, 'direct'])->name('messages.direct');
    Route::inertia('help', 'help/Index')->name('help');
    Route::get('scan', [ScanController::class, 'index'])->name('scan');
    Route::post('scan/read', [ScanController::class, 'read'])->middleware('throttle:30,1')->name('scan.read');
    Route::get('search', SearchController::class)->middleware('throttle:120,1')->name('search');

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

    // Ask to reopen the latest completed stage; an admin decides.
    Route::post('cars/{car}/reopen', [ReopenController::class, 'store'])->middleware('throttle:20,1')->name('cars.reopen');
    Route::post('reopen-requests/{reopenRequest}/decide', [ReopenController::class, 'decide'])->name('reopen.decide');

    // Alerts: the page, mark read, and each person's alert settings.
    Route::get('alerts', [AlertController::class, 'index'])->name('alerts');
    Route::get('alerts/latest', [AlertController::class, 'latest'])->middleware('throttle:60,1')->name('alerts.latest');
    Route::post('alerts/read-all', [AlertController::class, 'readAll'])->name('alerts.read-all');
    Route::post('alerts/{alert}/read', [AlertController::class, 'read'])->whereUuid('alert')->name('alerts.read');
    Route::get('settings/alerts', [AlertController::class, 'settings'])->name('alerts.settings');
    Route::patch('settings/alerts', [AlertController::class, 'updateSettings'])->name('alerts.settings.update');

    // Intercom tasks.
    Route::get('intercom', [TaskController::class, 'index'])->name('intercom');
    Route::get('tasks/options', [TaskController::class, 'options'])->name('tasks.options');
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::post('tasks/{task}/receive', [TaskController::class, 'receive'])->name('tasks.receive');
        Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
        Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    });

    // Chat: comments and replies with @mentions.
    Route::post('cars/{car}/comments', [CommentController::class, 'store'])
        ->middleware('throttle:60,1')->name('cars.comments.store');

    // Documents: upload, view (private files, served only here), delete, cover photo.
    Route::scopeBindings()->group(function () {
        Route::post('cars/{car}/documents', [DocumentController::class, 'store'])
            ->middleware('throttle:30,1')->name('cars.documents.store');
        Route::get('cars/{car}/documents/{document}', [DocumentController::class, 'show'])->name('cars.documents.show');
        Route::delete('cars/{car}/documents/{document}', [DocumentController::class, 'destroy'])->name('cars.documents.destroy');
        Route::post('cars/{car}/documents/{document}/cover', [DocumentController::class, 'cover'])->name('cars.documents.cover');
    });

    // Lifecycle: cancel (Car Sale to Forwarder), release, internal claims.
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('cars/{car}/cancel', [LifecycleController::class, 'cancel'])->name('cars.cancel');
        Route::post('cars/{car}/release', [LifecycleController::class, 'release'])->name('cars.release');
        Route::patch('cars/{car}/claims', [LifecycleController::class, 'claim'])->name('cars.claims');
    });

    // Docs Dispatch: record a dispatch, then whether it arrived.
    Route::middleware('throttle:30,1')->scopeBindings()->group(function () {
        Route::post('cars/{car}/dispatches', [DispatchController::class, 'store'])->name('cars.dispatches.store');
        Route::post('cars/{car}/dispatches/{dispatch}/receipt', [DispatchController::class, 'receipt'])->name('cars.dispatches.receipt');
    });

    // Finance: payment set by hand, with the reason.
    Route::post('cars/{car}/finance/payment', [PaymentController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('cars.finance.payment');
    Route::post('cars/{car}/finance/reversal', [PaymentController::class, 'reverse'])
        ->middleware('throttle:30,1')
        ->name('cars.finance.reversal');
    Route::post('cars/{car}/finance/reversal/resolve', [PaymentController::class, 'resolve'])
        ->middleware('throttle:30,1')
        ->name('cars.finance.reversal.resolve');

    // Inspection failed: decision, repair cycle, re-inspection, re-auction sale.
    Route::middleware('throttle:60,1')->prefix('cars/{car}/inspection')->name('cars.inspection.')->group(function () {
        Route::post('decision', [InspectionController::class, 'decide'])->name('decide');
        Route::patch('repair', [InspectionController::class, 'repair'])->name('repair');
        Route::post('repair/done', [InspectionController::class, 'repairDone'])->name('repair-done');
        Route::post('reinspection', [InspectionController::class, 'reinspection'])->name('reinspection');
        Route::post('reauction/sale', [InspectionController::class, 'sell'])->name('sell');
    });

    // Inland request panel: send (or another company), reply, arrival at the yard.
    Route::middleware('throttle:30,1')->prefix('cars/{car}/inland')->name('cars.inland.')->group(function () {
        Route::post('request', [InlandController::class, 'send'])->name('send');
        Route::post('reply', [InlandController::class, 'reply'])->name('reply');
        Route::post('arrival', [InlandController::class, 'arrival'])->name('arrival');
    });
});

require __DIR__.'/settings.php';
