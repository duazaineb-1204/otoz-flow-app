<?php

namespace App\Actions\Cars;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\ReauctionRecord;
use App\Models\StageHistory;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\InternalClaims;
use App\Support\StageCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A car's lifecycle (PLAN.md 4.4; reference LifecycleService, ArchiveService):
 *
 * - cancel: only from Car Sale to Forwarder (conflict C3), with a reason.
 *   The car leaves the flow, is archived and Vehicle check turns No.
 * - release: back to active at the same stage while that stage is still
 *   cancellable; the clock in the stage starts again.
 * - refresh: through every stage (or sold at re-auction) the car is Fully
 *   Completed when the internal claims are done, otherwise Partially
 *   Completed; both are archived once. Otherwise it stays active.
 */
class Lifecycle
{
    public function cancel(Car $car, string $reason, ?string $note, User $user): void
    {
        DB::transaction(function () use ($car, $reason, $note, $user) {
            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

            if ($car->lifecycle_status !== Car::LIFECYCLE_ACTIVE || ! StageCatalog::isCancellable((int) $car->current_stage)) {
                throw ValidationException::withMessages(['cancel' => __('lifecycle.cannot_cancel')]);
            }

            $now = now();
            $stage = StageRules::for(CarStateBuilder::for($car))->currentStage();

            if ($stage !== null) {
                StageHistory::close($car, $stage, $now);
            }

            $car->forceFill([
                'lifecycle_status' => Car::LIFECYCLE_CANCELLED,
                'cancel_reason' => $reason,
                'cancel_note' => $note,
                'cancelled_at' => $now,
                'cancelled_at_stage' => $car->current_stage,
                'archived_at' => $car->archived_at ?? $now,
            ])->save();

            $car->carSale()->updateOrCreate([], ['vehicle_check' => StageRules::NO]);

            $this->log($car, $user, 'lifecycle.cancelled', $reason, $note);
        });
    }

    public function release(Car $car, User $user): void
    {
        DB::transaction(function () use ($car, $user) {
            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

            $stage = $car->cancelled_at_stage ?? $car->current_stage;

            if ($car->lifecycle_status !== Car::LIFECYCLE_CANCELLED || ! StageCatalog::isCancellable((int) $stage)) {
                throw ValidationException::withMessages(['release' => __('lifecycle.cannot_release')]);
            }

            $now = now();

            $car->forceFill([
                'lifecycle_status' => Car::LIFECYCLE_ACTIVE,
                'cancel_reason' => null,
                'cancel_note' => null,
                'cancelled_at' => null,
                'cancelled_at_stage' => null,
                'archived_at' => null,
                'stage_entered_at' => $now,
            ])->save();

            $car->carSale()->updateOrCreate([], ['vehicle_check' => StageRules::YES]);

            $current = StageRules::for(CarStateBuilder::for($car->fresh(CarStateBuilder::RELATIONS)))->currentStage();

            if ($current !== null) {
                $car->stageHistory()->create(['stage' => $current, 'entered_at' => $now]);
            }

            $this->log($car, $user, 'lifecycle.released', $current, null);
        });
    }

    /**
     * Work the lifecycle out again after completing the last stage, a
     * re-auction sale, or a claim changing. Cancelled cars stay as they
     * are. Returns the lifecycle now.
     */
    public function refresh(Car $car, ?User $user = null): string
    {
        $car = $car->fresh(CarStateBuilder::RELATIONS);

        if ($car->lifecycle_status === Car::LIFECYCLE_CANCELLED) {
            return Car::LIFECYCLE_CANCELLED;
        }

        $rules = StageRules::for(CarStateBuilder::for($car));
        $sold = $car->reauction?->status === ReauctionRecord::STATUS_COMPLETED;
        $finished = $sold || $rules->currentStage() === null;

        $status = match (true) {
            ! $finished => Car::LIFECYCLE_ACTIVE,
            InternalClaims::for($car)->complete() => Car::LIFECYCLE_FULLY,
            default => Car::LIFECYCLE_PARTIAL,
        };

        if ($status !== $car->lifecycle_status) {
            $before = $car->lifecycle_status;

            $car->forceFill([
                'lifecycle_status' => $status,
                // Archived once, stamped with the first closing event; back to active clears it.
                'archived_at' => $status === Car::LIFECYCLE_ACTIVE ? null : ($car->archived_at ?? now()),
            ])->save();

            $car->activityLogs()->create([
                'user_id' => $user?->id,
                'type' => ActivityLog::TYPE_LIFECYCLE,
                'field' => 'lifecycle.status',
                'old_value' => $before,
                'new_value' => $status,
            ]);
        }

        return $status;
    }

    private function log(Car $car, User $user, string $field, ?string $value, ?string $message): void
    {
        $car->activityLogs()->create([
            'user_id' => $user->id,
            'type' => ActivityLog::TYPE_LIFECYCLE,
            'stage' => StageRules::for(CarStateBuilder::for($car->fresh(CarStateBuilder::RELATIONS)))->currentStage(),
            'field' => $field,
            'new_value' => $value,
            'message' => $message,
        ]);
    }
}
