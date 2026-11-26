<?php

namespace App\Actions\Finance;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\FinanceStage;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Services\Flow\StageRules;
use App\Support\Alerts;
use App\Support\StageCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reversed payments (DECISIONS.md D1). The accounting ledger never applies
 * a reversal by itself, so a person records it here with the reason.
 *
 * A reversal after Fully Paid opens a hold: a critical "Payment reversed"
 * alert goes out and BL Release is blocked until someone records that the
 * money is in again (resolve). Both work at any stage while the car is
 * active, because a reversal usually arrives after Finance is done.
 */
class PaymentReversals
{
    /**
     * Record a reversal: the payment drops to the given share (0 = unpaid).
     */
    public function reverse(Car $car, int $percentage, string $reason, User $user): void
    {
        DB::transaction(function () use ($car, $percentage, $reason, $user) {
            $car = Car::query()->lockForUpdate()->findOrFail($car->id);
            $finance = $this->openFinance($car);

            if ($finance->payment_status === null || $finance->reversal_open_at !== null) {
                throw ValidationException::withMessages(['reversal' => __('payment.nothing_to_reverse')]);
            }

            $before = $finance->payment_status;
            $after = $percentage > 0 ? 'partially_paid' : null;
            $afterFullyPaid = $before === StageRules::FULLY_PAID;

            $finance->forceFill([
                'payment_status' => $after,
                'payment_percentage' => $percentage > 0 ? $percentage : null,
                'reversal_open_at' => $afterFullyPaid ? now() : null,
            ])->save();

            self::log($car, PaymentEvent::REVERSAL, $before, $after, $percentage, $reason, $user);

            if ($afterFullyPaid) {
                Alerts::send('payment_reversed', FlowAlert::CRITICAL, 'deadline', $car->id, $car->folder_no, [
                    'user' => $user->name, 'reason' => mb_strimwidth($reason, 0, 140, '…'),
                ]);
            }
        });
    }

    /**
     * The money is in again: Fully Paid, and the BL Release hold is lifted.
     */
    public function resolve(Car $car, string $reason, User $user): void
    {
        DB::transaction(function () use ($car, $reason, $user) {
            $car = Car::query()->lockForUpdate()->findOrFail($car->id);
            $finance = $this->openFinance($car);

            if ($finance->reversal_open_at === null) {
                throw ValidationException::withMessages(['reversal' => __('payment.no_open_reversal')]);
            }

            $before = $finance->payment_status;

            $finance->forceFill([
                'payment_status' => StageRules::FULLY_PAID,
                'payment_percentage' => 100,
                'payment_source' => SetPaymentByHand::SOURCE_MANUAL,
                'payment_reason' => $reason,
                'payment_set_by' => $user->id,
                'payment_set_at' => now(),
                'reversal_open_at' => null,
            ])->save();

            self::log($car, PaymentEvent::RESOLVED, $before, StageRules::FULLY_PAID, 100, $reason, $user);
        });
    }

    /**
     * One history line plus the activity entry the drawer already shows.
     */
    public static function log(Car $car, string $kind, ?string $before, ?string $after, ?int $percentage, string $reason, User $user): void
    {
        $car->paymentEvents()->create([
            'kind' => $kind,
            'status_before' => $before,
            'status_after' => $after,
            'percentage_after' => $percentage,
            'reason' => $reason,
            'user_id' => $user->id,
            'occurred_at' => now(),
        ]);

        $car->activityLogs()->create([
            'user_id' => $user->id,
            'type' => ActivityLog::TYPE_PAYMENT,
            'stage' => StageCatalog::FINANCE,
            'field' => "payment.{$kind}",
            'old_value' => $before,
            'new_value' => $after,
            'message' => $reason,
        ]);
    }

    private function openFinance(Car $car): FinanceStage
    {
        if ($car->lifecycle_status !== Car::LIFECYCLE_ACTIVE) {
            throw ValidationException::withMessages(['reversal' => __('payment.car_closed')]);
        }

        return $car->finance()->firstOrCreate([]);
    }
}
