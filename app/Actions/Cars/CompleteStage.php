<?php

namespace App\Actions\Cars;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\StageHistory;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\Alerts;
use App\Support\StageCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Mark stage as completed" (PLAN.md 4.2): refused unless the stage is the
 * current one with nothing missing and nothing blocking. Then it records
 * the completion, moves the car to the next stage that applies (skipping
 * the others), closes the time spent in the stage, and logs it.
 *
 * Returns the stage the car is now in (null after Completed).
 */
class CompleteStage
{
    public function __construct(private Lifecycle $lifecycle) {}

    public function handle(Car $car, string $stage, User $user): ?string
    {
        return DB::transaction(function () use ($car, $stage, $user) {
            // One completion at a time per car (two people clicking at once).
            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);
            $rules = StageRules::for(CarStateBuilder::for($car));

            $this->ensureCompletable($rules, $stage);

            $now = now();

            $car->completions()->create([
                'stage' => $stage,
                'completed_at' => $now,
                'completed_by' => $user->id,
            ]);
            $car->load('completions');

            if ($stage === StageCatalog::INLAND) {
                $this->closeInland($car);
            }

            $after = StageRules::for(CarStateBuilder::for($car));
            $next = $after->currentStage();

            StageHistory::close($car, $stage, $now);

            if ($next !== null) {
                $car->stageHistory()->create(['stage' => $next, 'entered_at' => $now]);
            }

            $car->current_stage = $after->currentNumber();
            $car->stage_entered_at = $now;
            $car->save();

            $car->activityLogs()->create([
                'user_id' => $user->id,
                'type' => ActivityLog::TYPE_STAGE,
                'stage' => $stage,
                'new_value' => $next,
            ]);

            Alerts::send('stage_completed', FlowAlert::SUCCESS, 'stage', $car->id, $car->folder_no, [
                'stage' => $stage, 'next' => $next, 'user' => $user->name,
            ], except: $user);

            // Through every stage: Fully or Partially Completed (PLAN.md 4.4).
            if ($next === null) {
                $this->lifecycle->refresh($car, $user);
            }

            return $next;
        });
    }

    /**
     * Inland done: the request counts as approved (the car is at the yard)
     * and Export Cert's inland transport is done.
     */
    private function closeInland(Car $car): void
    {
        $request = $car->inlandRequest;

        if ($request !== null && ! $request->isApproved()) {
            $request->markApproved();
        }

        $car->exportCert()->updateOrCreate([], ['in_land_transport' => 'done']);
    }

    private function ensureCompletable(StageRules $rules, string $stage): void
    {
        $reason = match (true) {
            $rules->status($stage) !== StageRules::STATUS_CURRENT => 'not_current',
            $rules->blockers($stage) !== [] => 'blocked',
            $rules->missing($stage) !== [] => 'missing',
            default => null,
        };

        if ($reason !== null) {
            throw ValidationException::withMessages(['stage' => __("completion.{$reason}")]);
        }
    }
}
