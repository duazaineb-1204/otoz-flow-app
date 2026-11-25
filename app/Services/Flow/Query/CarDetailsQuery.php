<?php

namespace App\Services\Flow\Query;

use App\Models\Car;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageFields;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use App\Support\WorkingDays;

/**
 * Everything the car drawer shows (design `drawer()` and `detailsTab()`):
 * the car's identity and details, where it is, and the rules' report for
 * every stage (the stepper and the stage summaries read it).
 */
final class CarDetailsQuery
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Car $car): array
    {
        $car->loadMissing([
            ...CarStateBuilder::RELATIONS,
            'make:id,name', 'carModel:id,name', 'destinationCountry:id,name,inspection_required',
            'destinationPort:id,name', 'loadPort:id,name', 'auctionSite:id,name', 'dealer:id,name',
            'yard:id,name', 'shippingAgent:id,name', 'owner:id,name', 'accessories:id,car_id,accessory',
        ]);

        $state = CarStateBuilder::for($car);
        $rules = StageRules::for($state);
        $stage = StageCatalog::get($rules->currentStage() ?? StageCatalog::COMPLETED);
        $days = WorkingDays::between($car->stage_entered_at ?? $car->created_at, now());

        return [
            'id' => $car->id,
            'folderNo' => $car->folder_no,
            'referenceNo' => $car->reference_no,
            'chassisNo' => $car->chassis_no,
            'lifecycle' => $car->lifecycle_status,
            'stage' => $stage->key,
            'days' => $days,
            'target' => $stage->targetWorkingDays,
            'late' => $days > $stage->targetWorkingDays,
            'report' => $rules->report(),
            'japanSideComplete' => $rules->japanSideComplete(),
            // Each stage's fields with value, choices, visibility and lock.
            'fields' => StageFields::forCar($car, $rules, $state),

            'vehicle' => [
                'year' => $car->registration_year,
                'month' => $car->manufacture_month,
                'make' => $car->make?->name,
                'model' => $car->carModel?->name,
                'modelCode' => $car->model_code,
                'mileageKm' => $car->mileage_km,
                'engineCc' => $car->engine_cc,
                'fuel' => $car->fuel_type,
                'transmission' => $car->transmission,
                'steering' => $car->steering,
                'drive' => $car->drive,
                'exteriorColour' => $car->exterior_colour,
                'interiorColour' => $car->interior_colour,
                'doors' => $car->doors,
                'seats' => $car->seats,
                'hasShaken' => $car->has_shaken,
            ],
            'purchase' => [
                'date' => $car->purchase_date?->toDateString(),
                'source' => $car->purchase_source,
                'auctionSite' => $car->auctionSite?->name,
                'lotNo' => $car->lot_no,
                'posNo' => $car->pos_no,
                'price' => $car->purchase_price,
                'currency' => $car->purchase_currency,
                'salePrice' => $car->sale_price,
                'saleCurrency' => $car->sale_currency,
            ],
            'destination' => [
                'countryId' => $car->destination_country_id,
                'country' => $car->destinationCountry?->name,
                'port' => $car->destinationPort?->name,
            ],
            'logistics' => [
                'loadPort' => $car->loadPort?->name,
                'yard' => $car->yard?->name,
                'shippingAgent' => $car->shippingAgent?->name,
            ],
            'dealer' => $car->dealer?->name,
            'owner' => $car->owner ? ['id' => $car->owner->id, 'name' => $car->owner->name] : null,
            'inspection' => [
                'required' => $car->carSale?->inspection_required === StageRules::YES,
                // Why: the client asked, or the destination country's rule.
                'reason' => $car->inspection_override ? 'override' : 'country',
            ],
            'accessories' => $car->accessories->pluck('accessory')->values(),
        ];
    }
}
