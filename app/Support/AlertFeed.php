<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The signed-in user's alert state, shared with every page as `alertState`
 * (HandleInertiaRequests). The bell, the rail's Alerts badge and Today's
 * critical banner all read this one value, so marking an alert read, or
 * the 30-second poll, updates them together.
 */
class AlertFeed
{
    public const LATEST = 8;

    public const CRITICAL = 3;

    /**
     * @return array{unread: int, latest: list<array<string, mixed>>, critical: list<array<string, mixed>>}
     */
    public static function for(User $user): array
    {
        return [
            'unread' => $user->unreadNotifications()->count(),
            'latest' => $user->notifications()->latest()->limit(self::LATEST)->get()
                ->map(fn (DatabaseNotification $n) => self::row($n))->values()->all(),
            'critical' => $user->unreadNotifications()->latest()->limit(20)->get()
                ->filter(fn (DatabaseNotification $n) => ($n->data['level'] ?? null) === 'critical')
                ->take(self::CRITICAL)
                ->map(fn (DatabaseNotification $n) => self::row($n))->values()->all(),
        ];
    }

    /**
     * One alert as the pages show it.
     *
     * @return array<string, mixed>
     */
    public static function row(DatabaseNotification $n): array
    {
        return [
            'id' => $n->id,
            'read' => $n->read_at !== null,
            'at' => $n->created_at->toIso8601String(),
            ...$n->data,
        ];
    }
}
