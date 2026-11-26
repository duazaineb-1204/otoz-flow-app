<?php

namespace App\Actions\Finance;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Set payment by hand" (PLAN.md 4.3, Finance; conflict C6): any Ops user,
 * with a reason, while Finance is the car's current step. The payment is
 * marked as set by hand so Finance chase can flag it; Fully Paid unlocks
 * BL Release.
 */
class SetPaymentByHand
{
    public const SOURCE_MANUAL = 'manual';

    public function handle(Car $car, string $status, ?int $percentage, string $reason, User $user): void
    {
        DB::transaction(function () use ($car, $status, $percentage, $reason, $user) {
            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

            $open = $car->lifecycle_status === Car::LIFECYCLE_ACTIVE
                && StageRules::for(CarStateBuilder::for($car))->status(StageCatalog::FINANCE) === StageRules::STATUS_CURRENT;

            if (! $open) {
                throw ValidationException::withMessages(['payment' => __('payment.not_open')]);
            }

            $finance = $car->finance()->firstOrCreate([]);
            $before = $finance->payment_status;

            $finance->forceFill([
                'payment_status' => $status,
                'payment_percentage' => $status === StageRules::FULLY_PAID ? 100 : $percentage,
                'payment_source' => self::SOURCE_MANUAL,
                'payment_reason' => $reason,
                'payment_set_by' => $user->id,
                'payment_set_at' => now(),
                // Fully Paid again lifts a reversal hold.
                'reversal_open_at' => $status === StageRules::FULLY_PAID ? null : $finance->reversal_open_at,
            ])->save();

            $car->paymentEvents()->create([
                'kind' => PaymentEvent::PAYMENT,
                'status_before' => $before,
                'status_after' => $status,
                'percentage_after' => $status === StageRules::FULLY_PAID ? 100 : $percentage,
                'reason' => $reason,
                'user_id' => $user->id,
                'occurred_at' => now(),
            ]);

            $car->activityLogs()->create([
                'user_id' => $user->id,
                'type' => ActivityLog::TYPE_PAYMENT,
                'stage' => StageCatalog::FINANCE,
                'field' => 'finance.payment_status',
                'old_value' => $before,
                'new_value' => $status,
                'message' => $reason,
            ]);
        });
    }
}
