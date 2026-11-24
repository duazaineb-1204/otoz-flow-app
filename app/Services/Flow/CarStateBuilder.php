<?php

namespace App\Services\Flow;

use App\Models\Car;
use App\Support\StageCatalog as S;

/**
 * Builds the rules' snapshot (CarState) from a car and its stage rows.
 *
 * Only Car Sale has a table so far; the other stages, documents, inland
 * requests, dispatches and completion records join here as their steps
 * land (PLAN.md section 6). Load the relations in RELATIONS first to avoid
 * a query per car.
 */
final class CarStateBuilder
{
    /** Relations a list of cars should eager-load before building states. */
    public const RELATIONS = ['carSale'];

    /** Car columns the rules read (requirement keys "car.<column>"). */
    private const CAR_FIELDS = [
        'folder_no', 'purchase_date', 'auction_site_id', 'destination_port_id', 'make_id',
        'chassis_no', 'purchase_price', 'shipping_agent_id', 'purchase_source', 'has_shaken', 'yard_id',
    ];

    public static function for(Car $car): CarState
    {
        $carSale = $car->carSale;

        return CarState::make([
            'car' => $car->only(self::CAR_FIELDS),
            'stages' => [
                S::CAR_SALE => $carSale?->only([
                    'vehicle_check', 'import_rule', 'inspection_required', 'accessories_required',
                    'customer_approval', 'proforma_invoice', 'auction_payment', 'car_purchased',
                ]) ?? [],
            ],
        ]);
    }
}
