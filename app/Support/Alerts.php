<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\FlowAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Sending alerts (design: "Everyone gets every alert; filter to what
 * matters to you"). Car alarms go to the whole active team, mentions and
 * task alerts to the people concerned; each person's alert settings
 * decide whether they get it.
 */
final class Alerts
{
    /**
     * @param  iterable<User>|null  $to  null = everyone active
     * @param  array<string, scalar|null>  $params
     */
    public static function send(
        string $type,
        string $level,
        string $kind,
        ?int $carId = null,
        ?string $folderNo = null,
        array $params = [],
        ?iterable $to = null,
        ?User $except = null,
    ): void {
        $recipients = collect($to ?? User::query()->whereNull('deactivated_at')->get())
            ->filter(fn (User $user) => $user->deactivated_at === null
                && ! $user->is($except)
                && FlowAlert::wanted($user, $level, $kind));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new FlowAlert($type, $level, $kind, $carId, $folderNo, $params));
        }
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, User>
     */
    public static function users(array $ids): Collection
    {
        return User::query()->whereIn('id', $ids)->get();
    }
}
