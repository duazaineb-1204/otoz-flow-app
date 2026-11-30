<?php

use App\Models\User;
use App\Notifications\FlowAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * One shared alert state (`alertState`) feeds the bell, the rail's Alerts
 * badge and Today's critical banner, and the layout polls only that prop
 * every 30 seconds (tests/js/alertsRegression.mjs checks the poll setup).
 */

function mention(User $user, string $folder, string $level = FlowAlert::INFO): void
{
    $user->notify(new FlowAlert('mention', $level, 'mention', null, $folder, ['user' => 'Aiko', 'text' => 'note']));
}

it('shares one alert state: the unread count, the latest eight and up to three critical', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    foreach (range(1, 10) as $n) {
        mention($user, "26-{$n}", $n <= 4 ? FlowAlert::CRITICAL : FlowAlert::INFO);
    }
    mention($other, '26-99');
    $user->notifications()->first()->markAsRead();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('alertState.unread', 9)
            ->has('alertState.latest', 8)
            ->has('alertState.critical', 3)
            ->missing('auth.unreadAlerts')
            ->missing('railCounts.alerts')
            ->missing('critical'));

    $state = $this->actingAs($user)->get(route('board'))->viewData('page')['props']['alertState'];
    expect(collect($state['latest'])->pluck('folderNo'))->not->toContain('26-99')
        ->and(collect($state['critical'])->pluck('level')->unique()->all())->toBe(['critical']);
});

it('reloads only the alert state, with the new count after marking one or all read', function () {
    $user = User::factory()->create();
    mention($user, '26-1', FlowAlert::CRITICAL);
    mention($user, '26-2');
    mention($user, '26-3');

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('alertState.unread', 3)
            ->reloadOnly('alertState', function (Assert $reload) {
                $reload->where('alertState.unread', 3)->missing('railCounts')->missing('summary');
            })
            ->tap(function () use ($user) {
                $critical = $user->unreadNotifications()->get()->firstWhere('data.level', FlowAlert::CRITICAL);
                $this->actingAs($user)->post(route('alerts.read', $critical->id))->assertRedirect();
            })
            ->reloadOnly('alertState', fn (Assert $reload) => $reload
                ->where('alertState.unread', 2)
                ->has('alertState.critical', 0))
            ->tap(fn () => $this->actingAs($user)->post(route('alerts.read-all'))->assertRedirect())
            ->reloadOnly('alertState', fn (Assert $reload) => $reload
                ->where('alertState.unread', 0)
                ->where('alertState.latest.0.read', true)));
});

it('shares no alert state with guests', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('alertState', null));
});
