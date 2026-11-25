<?php

namespace App\Actions\Cars;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\InternalClaims;
use App\Support\StageCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One internal claim's status (design "Claims and fully-completed
 * checklist"): while the car is at Completed, or Partially Completed.
 * Closing the last open claim makes the car Fully Completed.
 */
class UpdateClaim
{
    public function __construct(private Lifecycle $lifecycle) {}

    public function handle(Car $car, string $claim, ?string $status, User $user): void
    {
        DB::transaction(function () use ($car, $claim, $status, $user) {
            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

            if (! self::open($car)) {
                throw ValidationException::withMessages(['claim' => __('lifecycle.claims_closed')]);
            }

            if ($claim === 'shaken' && ! InternalClaims::for($car)->shakenApplies()) {
                throw ValidationException::withMessages(['claim' => __('lifecycle.no_shaken')]);
            }

            $column = "{$claim}_claim_status";
            $before = $car->getAttribute($column);

            if ($before === $status) {
                return;
            }

            $car->forceFill([$column => $status])->save();

            $car->activityLogs()->create([
                'user_id' => $user->id,
                'type' => ActivityLog::TYPE_CLAIM,
                'stage' => StageCatalog::COMPLETED,
                'field' => "claim.{$claim}",
                'old_value' => $before,
                'new_value' => $status,
            ]);

            $this->lifecycle->refresh($car, $user);
        });
    }

    /**
     * Claims are worked at Completed (current), and after it while the car
     * is Partially Completed.
     */
    public static function open(Car $car): bool
    {
        return $car->lifecycle_status === Car::LIFECYCLE_PARTIAL
            || ($car->lifecycle_status === Car::LIFECYCLE_ACTIVE
                && StageRules::for(CarStateBuilder::for($car))->status(StageCatalog::COMPLETED) === StageRules::STATUS_CURRENT);
    }
}
