<?php

namespace App\Services\Flow;

use App\Models\Car;
use App\Models\DocumentDispatch;
use App\Models\ReauctionRecord;
use App\Support\StageCatalog;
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
        'completions', 'inlandRequest', 'repairCycle', 'reauction', 'dispatches', 'documents:id,car_id,type',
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

        $stages[StageCatalog::INSP_SHIP] = [...$stages[StageCatalog::INSP_SHIP], ...self::repair($car)];

        return CarState::make([
            'car' => self::values($car, self::CAR_FIELDS),
            'stages' => $stages,
            'completed' => $car->completions->pluck('stage')->all(),
            'inland' => self::inland($car),
            // A slot counts as uploaded only when a file exists (PLAN.md 4.6).
            'documents' => $car->documents->pluck('type')->unique()->values()->all(),
            'dispatches' => $car->dispatches->map(fn (DocumentDispatch $dispatch) => [
                'documents' => $dispatch->documents,
                'method' => $dispatch->method,
                'tracking_no' => $dispatch->tracking_no,
            ])->all(),
            'reauction' => match ($car->reauction?->status) {
                ReauctionRecord::STATUS_REQUESTED => CarState::REAUCTION_IN_PROGRESS,
                ReauctionRecord::STATUS_COMPLETED => CarState::REAUCTION_SOLD,
                default => null,
            },
        ]);
    }

    /**
     * Inspection failure under the names the rules use: the decision from
     * the stage row, the rest from the repair cycle in play.
     *
     * @return array<string, mixed>
     */
    private static function repair(Car $car): array
    {
        $cycle = $car->repairCycle;

        return [
            'repair_decision' => $car->inspection?->repair_decision,
            're_inspection_customer_approval' => $cycle?->customer_approval,
            're_inspection_requested' => $cycle?->re_inspection_requested ?? false,
            're_inspection_cost' => $cycle?->re_inspection_cost,
            're_inspection_date' => $cycle?->re_inspection_date?->format('Y-m-d'),
            're_inspection_result' => $cycle?->re_inspection_result,
        ];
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
