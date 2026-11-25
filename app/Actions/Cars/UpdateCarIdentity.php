<?php

namespace App\Actions\Cars;

use App\Models\Car;
use App\Models\Country;
use App\Models\Port;
use App\Services\Flow\InspectionRule;
use Illuminate\Support\Facades\DB;

/**
 * Edit identity (design `editid`): folder, reference and chassis numbers,
 * and the destination. A new destination applies the inspection rule again
 * (PLAN.md 4.7) and refreshes the destination port.
 */
class UpdateCarIdentity
{
    /**
     * @param  array{folder_no: string, reference_no: string, chassis_no: string, destination_country_id: int|null}  $input
     */
    public function handle(Car $car, array $input): Car
    {
        return DB::transaction(function () use ($car, $input) {
            $destinationChanged = (int) $car->destination_country_id !== (int) $input['destination_country_id'];

            $car->fill($input);

            if ($destinationChanged) {
                $country = $input['destination_country_id'] ? Country::find($input['destination_country_id']) : null;
                $car->destination_port_id = Port::onlyDestinationOf($country);
            }

            $car->save();

            if ($destinationChanged) {
                $car->carSale()->updateOrCreate([], [
                    'inspection_required' => InspectionRule::for($car->destinationCountry()->first(), (bool) $car->inspection_override),
                ]);
            }

            return $car;
        });
    }
}
