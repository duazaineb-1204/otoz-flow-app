<?php

namespace App\Services\Flow;

use App\Models\Car;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Builds the rules' snapshot (CarState) from a car and its stage rows.
 *
 * Stage rows come from StageFields::RELATIONS, completed stages from the
 * completion records, Inland from the open request. Documents and
 * dispatches join here as their steps land
 * (PLAN.md section 6). Eager-load RELATIONS for lists of cars.
 */
final class CarStateBuilder
{
    /** Relations a list of cars should eager-load before building states. */
    public const RELATIONS = [
        'carSale', 'exportCert', 'inspection', 'forwarder', 'finance', 'blRelease', 'accessoriesStage', 'closing',
        'completions', 'inlandRequest',
    ];

    /** Car columns the rules read (requirement keys "car.<column>"). */
    private const CAR_FIELDS = [
        'folder_no', 'purchase_date', 'auction_site_id', 'destination_port_id', 'make_id',
        'chassis_no', 'purchase_price', 'shipping_agent_id', 'purchase_source', 'has_shaken', 'yard_id',
    ];

    public static function for(Car $car): CarState
    {
        $stages = [];

        foreach (StageFields::RELATIONS as $stage => $relation) {
            $stages[$stage] = self::values($car->{$relation});
        }

        return CarState::make([
            'car' => self::values($car, self::CAR_FIELDS),
            'stages' => $stages,
            'completed' => $car->completions->pluck('stage')->all(),
            'inland' => self::inland($car),
        ]);
    }

    /**
     * The open inland request, under the names the rules use.
     *
     * @return array<string, mixed>
     */
    private static function inland(Car $car): array
    {
        $request = $car->inlandRequest;

        return $request === null ? [] : [
            'company_id' => $request->inland_company_id,
            'party_mode' => $request->party_mode,
            'sender_name' => $request->sender_name,
            'receiver_name' => $request->receiver_name,
            'requested_at' => $request->requested_at?->toIso8601String(),
            'receiver_at' => $request->receiver_at?->toIso8601String(),
        ];
    }

    /**
     * A row's values as the rules compare them: booleans as booleans,
     * dates as Y-m-d.
     *
     * @param  list<string>|null  $columns  defaults to the model's fillable columns
     * @return array<string, mixed>
     */
    public static function values(?Model $row, ?array $columns = null): array
    {
        if ($row === null) {
            return [];
        }

        $values = [];

        foreach ($columns ?? $row->getFillable() as $column) {
            $value = $row->getAttribute($column);
            $values[$column] = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        return $values;
    }
}
