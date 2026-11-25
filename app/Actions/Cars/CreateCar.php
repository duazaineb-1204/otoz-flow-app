<?php

namespace App\Actions\Cars;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Country;
use App\Models\Port;
use App\Models\User;
use App\Services\Flow\InspectionRule;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Add Car: a new folder, starting in Car Sale (PLAN.md 4.3, Car Sale).
 *
 * Car Sale is pre-filled as in the reference: the car is bought, the
 * import rule is pending unless chosen, accessories are required if any
 * were ticked, and inspection follows the destination country (or the
 * "client requested inspection" override).
 */
class CreateCar
{
    /**
     * @param  array<string, mixed>  $input  validated Add Car fields
     */
    public function handle(array $input, User $creator): Car
    {
        return DB::transaction(function () use ($input, $creator) {
            $accessories = $input['accessories'] ?? [];
            $country = isset($input['destination_country_id'])
                ? Country::find($input['destination_country_id'])
                : null;

            $car = new Car(Arr::except($input, ['accessories', 'import_rule']));
            $car->destination_port_id = Port::onlyDestinationOf($country);
            $car->current_stage = 0;
            $car->stage_entered_at = now();
            $car->lifecycle_status = Car::LIFECYCLE_ACTIVE;
            $car->created_by = $creator->id;
            $car->save();

            foreach ($accessories as $accessory) {
                $car->accessories()->create(['accessory' => $accessory]);
            }

            $car->carSale()->create([
                'car_purchased' => true,
                'import_rule' => $input['import_rule'] ?? 'pending',
                'accessories_required' => $accessories === [] ? StageRules::NO : StageRules::YES,
                'inspection_required' => InspectionRule::for($country, (bool) ($input['inspection_override'] ?? false)),
            ]);

            $car->stageHistory()->create(['stage' => StageCatalog::CAR_SALE, 'entered_at' => $car->stage_entered_at]);

            $car->activityLogs()->create(['user_id' => $creator->id, 'type' => ActivityLog::TYPE_CREATED]);

            return $car;
        });
    }
}
