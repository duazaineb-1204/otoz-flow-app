<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Alerts page (design `alertsPage()`) and the alert settings
 * (design Account → Alerts).
 */
class AlertController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('alerts/Index', [
            'alerts' => $request->user()->notifications()->latest()->limit(200)->get()
                ->map(fn (DatabaseNotification $n) => [
                    'id' => $n->id,
                    'read' => $n->read_at !== null,
                    'at' => $n->created_at->toIso8601String(),
                    ...$n->data,
                ])->values(),
        ]);
    }

    public function read(Request $request, string $alert): RedirectResponse
    {
        $request->user()->notifications()->whereKey($alert)->firstOrFail()->markAsRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    public function settings(Request $request): Response
    {
        return Inertia::render('settings/Alerts', [
            'preferences' => [
                'critical' => true, 'mentions' => true, 'success' => true,
                ...($request->user()->alert_preferences ?? []),
            ],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'critical' => ['required', 'boolean'],
            'mentions' => ['required', 'boolean'],
            'success' => ['required', 'boolean'],
        ]);

        $request->user()->forceFill(['alert_preferences' => array_map('boolval', $validated)])->save();

        return back();
    }
}
