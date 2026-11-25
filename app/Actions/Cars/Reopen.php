<?php

namespace App\Actions\Cars;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\ReopenRequest;
use App\Models\StageHistory;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\Alerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ask to reopen (PLAN.md 2.3, 3.5; design `reopen` modal): only the
 * latest completed stage, and not once a later stage is done; one open
 * request per car. An admin approves (the stage opens again and must be
 * completed again with all checks) or refuses with a reason; the
 * requester gets an alert either way.
 */
class Reopen
{
    public function __construct(private Lifecycle $lifecycle) {}

    /**
     * The stage that may be reopened: the latest completed one on the
     * car's path (null when none, or the car is cancelled).
     */
    public static function latestCompleted(Car $car): ?string
    {
        if ($car->lifecycle_status === Car::LIFECYCLE_CANCELLED) {
            return null;
        }

        $path = StageRules::for(CarStateBuilder::for($car))->path();
        $done = $car->completions->pluck('stage')->all();
        $completed = array_values(array_filter($path, fn (string $stage) => in_array($stage, $done, true)));

        return $completed === [] ? null : end($completed);
    }

    public function request(Car $car, string $stage, string $reason, User $user): ReopenRequest
    {
        return DB::transaction(function () use ($car, $stage, $reason, $user) {
            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

            if ($stage !== self::latestCompleted($car)) {
                throw ValidationException::withMessages(['stage' => __('reopen.latest_only')]);
            }

            if ($car->reopenRequests()->where('status', ReopenRequest::PENDING)->exists()) {
                throw ValidationException::withMessages(['stage' => __('reopen.already_asked')]);
            }

            $request = $car->reopenRequests()->create([
                'stage' => $stage, 'reason' => $reason, 'requested_by' => $user->id, 'status' => ReopenRequest::PENDING,
            ]);

            $this->log($car, $user, 'reopen.requested', $stage, $reason);

            Alerts::send('reopen_requested', FlowAlert::WARNING, 'stage', $car->id, $car->folder_no,
                ['stage' => $stage, 'user' => $user->name, 'reason' => mb_strimwidth($reason, 0, 140, '…')],
                User::query()->where('is_admin', true)->whereNull('deactivated_at')->get(), except: $user);

            return $request;
        });
    }

    public function decide(ReopenRequest $request, bool $approve, ?string $refusal, User $admin): void
    {
        DB::transaction(function () use ($request, $approve, $refusal, $admin) {
            $request = ReopenRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($request->status !== ReopenRequest::PENDING) {
                throw ValidationException::withMessages(['request' => __('reopen.decided')]);
            }

            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($request->car_id);

            if ($approve && $request->stage !== self::latestCompleted($car)) {
                throw ValidationException::withMessages(['request' => __('reopen.latest_only')]);
            }

            $request->forceFill([
                'status' => $approve ? ReopenRequest::APPROVED : ReopenRequest::REFUSED,
                'decided_by' => $admin->id,
                'decided_at' => now(),
                'refusal_reason' => $approve ? null : $refusal,
            ])->save();

            if ($approve) {
                $this->reopen($car, $request->stage);
            }

            $this->log($car, $admin, $approve ? 'reopen.approved' : 'reopen.refused', $request->stage, $refusal);

            Alerts::send($approve ? 'reopen_approved' : 'reopen_refused', $approve ? FlowAlert::SUCCESS : FlowAlert::WARNING,
                'stage', $car->id, $car->folder_no, ['stage' => $request->stage, 'reason' => $refusal],
                Alerts::users(array_filter([$request->requested_by])));
        });
    }

    /**
     * The stage opens again: its completion goes, the car is back in it
     * (a fresh stretch of time), and a closed car becomes active again.
     */
    private function reopen(Car $car, string $stage): void
    {
        $now = now();
        $current = StageRules::for(CarStateBuilder::for($car))->currentStage();

        if ($current !== null) {
            StageHistory::close($car, $current, $now);
        }

        $car->completions()->where('stage', $stage)->delete();
        $car->load('completions');

        $car->stageHistory()->create(['stage' => $stage, 'entered_at' => $now]);
        $car->forceFill([
            'current_stage' => StageRules::for(CarStateBuilder::for($car))->currentNumber(),
            'stage_entered_at' => $now,
        ])->save();

        $this->lifecycle->refresh($car);
    }

    private function log(Car $car, User $user, string $field, string $stage, ?string $message): void
    {
        $car->activityLogs()->create([
            'user_id' => $user->id,
            'type' => ActivityLog::TYPE_STAGE,
            'stage' => $stage,
            'field' => $field,
            'message' => $message,
        ]);
    }
}
