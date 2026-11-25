<?php

namespace App\Actions\Inspection;

use App\Actions\Cars\Lifecycle;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\ReauctionRecord;
use App\Models\RepairCycle;
use App\Models\StageHistory;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * After a failed inspection (PLAN.md 4.3, Insp & Ship; reference
 * InspectionFailureWorkflowService). Flow never decides on its own:
 *
 * - decide: repair (opens a repair cycle) or re-auction (opens the
 *   re-auction record). Needs the failure reason; never changed once set.
 * - repair: quoted and actual cost, date, notes, the customer's answer.
 * - repairDone: needs the date, the actual cost and the customer's answer.
 *   "Yes" asks for a re-inspection; "no" ends with the repair invoice.
 * - reinspection: passed (the new IC finishes the stage) or failed (the
 *   cycle closes and a new decision is needed).
 * - sell: the re-auction sale, with profit or loss when purchase and sale
 *   share a currency. The car is then partially completed at stage 9 and
 *   archived.
 *
 * All only while Insp & Ship is the car's current step.
 */
class InspectionFailure
{
    public function __construct(private Lifecycle $lifecycle) {}

    public function decide(Car $car, string $decision, User $user): void
    {
        DB::transaction(function () use ($car, $decision, $user) {
            $car = $this->lockFailed($car);
            $stage = $car->inspection;

            if (blank($stage->fail_reason)) {
                throw ValidationException::withMessages(['fail_reason' => __('inspection.reason_first')]);
            }

            if ($stage->repair_decision !== null) {
                throw ValidationException::withMessages(['decision' => __('inspection.already_decided')]);
            }

            $stage->forceFill([
                'repair_decision' => $decision,
                'repair_decided_at' => now(),
                'repair_decided_by' => $user->id,
            ])->save();

            if ($decision === StageRules::DECISION_REPAIR) {
                $car->repairCycles()->create([
                    'cycle_number' => ($car->repairCycles()->max('cycle_number') ?? 0) + 1,
                    'status' => RepairCycle::STATUS_OPEN,
                    'failure_reason' => $stage->fail_reason,
                    'created_by' => $user->id,
                ]);
            } else {
                $car->reauctionRecords()->create([
                    'reason' => $stage->fail_reason,
                    'status' => ReauctionRecord::STATUS_REQUESTED,
                    'purchase_price' => $car->purchase_price,
                    'purchase_currency' => $car->purchase_currency,
                    'requested_by' => $user->id,
                ]);
            }

            $this->log($car, $user, 'inspection.decision', $decision);
        });
    }

    /**
     * @param  array{quoted_cost?: array{amount: string, currency: string}|null, actual_cost?: array{amount: string, currency: string}|null, repair_date?: string|null, notes?: string|null, customer_approval?: string|null}  $input
     */
    public function repair(Car $car, array $input, User $user): void
    {
        DB::transaction(function () use ($car, $input) {
            $cycle = $this->openCycle($this->lockFailed($car));

            foreach (['quoted_cost', 'actual_cost'] as $money) {
                if (array_key_exists($money, $input)) {
                    $cycle->{$money} = $input[$money]['amount'] ?? null;
                    $cycle->{"{$money}_currency"} = $input[$money]['currency'] ?? null;
                }
            }

            foreach (['repair_date', 'notes', 'customer_approval'] as $field) {
                if (array_key_exists($field, $input)) {
                    $cycle->{$field} = $input[$field];
                }
            }

            $cycle->save();
        });
    }

    public function repairDone(Car $car, User $user): void
    {
        DB::transaction(function () use ($car, $user) {
            $car = $this->lockFailed($car);
            $cycle = $this->openCycle($car);

            $missing = array_keys(array_filter([
                'repair_date' => $cycle->repair_date === null,
                'actual_cost' => $cycle->actual_cost === null,
                'customer_approval' => $cycle->customer_approval === null,
                // The repair invoice uploaded (reference completeRepair).
                'repair_invoice' => ! $car->documents->contains('type', 'repair_invoice'),
            ]));

            if ($missing !== []) {
                throw ValidationException::withMessages(
                    array_fill_keys($missing, __('inspection.repair_needs')),
                );
            }

            $cycle->status = RepairCycle::STATUS_REPAIRED;
            $cycle->repair_completed_at = now();
            $cycle->re_inspection_requested = $cycle->customer_approval === StageRules::YES;
            $cycle->save();

            $this->log($car, $user, 'inspection.repaired', $cycle->re_inspection_requested ? 'reinspection' : 'no_reinspection');
        });
    }

    /**
     * @param  array{amount: string, currency: string}|null  $cost
     */
    public function reinspection(Car $car, string $result, DateTimeInterface $date, ?array $cost, User $user): void
    {
        DB::transaction(function () use ($car, $result, $date, $cost, $user) {
            $car = $this->lockFailed($car);
            $cycle = $car->repairCycle;

            if ($cycle === null || ! $cycle->awaitsReinspection()) {
                throw ValidationException::withMessages(['reinspection' => __('inspection.no_reinspection')]);
            }

            $cycle->fill([
                're_inspection_result' => $result,
                're_inspection_date' => $date,
                're_inspection_cost' => $cost['amount'] ?? null,
                're_inspection_cost_currency' => $cost['currency'] ?? null,
            ]);

            if ($result === StageRules::RESULT_PASS) {
                $cycle->status = RepairCycle::STATUS_PASSED;
            } else {
                // Failed again: this cycle closes and a new decision is needed.
                $cycle->status = RepairCycle::STATUS_FAILED;
                $cycle->closed_at = now();
                $car->inspection->forceFill(['repair_decision' => null, 'repair_decided_at' => null, 'repair_decided_by' => null])->save();
            }

            $cycle->save();

            $this->log($car, $user, 'inspection.reinspection', $result);
        });
    }

    /**
     * @param  array{sale_method: string, buyer_name?: string|null, dealer_id?: int|null, auction_site_id?: int|null, lot_no?: string|null, sale_price: array{amount: string, currency: string}, sale_date: string}  $input
     */
    public function sell(Car $car, array $input, User $user): ReauctionRecord
    {
        return DB::transaction(function () use ($car, $input, $user) {
            $car = $this->lockFailed($car);
            $record = $car->reauction;

            if ($record === null || $record->status !== ReauctionRecord::STATUS_REQUESTED) {
                throw ValidationException::withMessages(['reauction' => __('inspection.no_reauction')]);
            }

            $local = $input['sale_method'] === ReauctionRecord::METHOD_LOCAL;
            $sale = $input['sale_price'];
            $sameCurrency = $record->purchase_currency === null || $record->purchase_currency === $sale['currency'];

            $record->fill([
                'status' => ReauctionRecord::STATUS_COMPLETED,
                'sale_method' => $input['sale_method'],
                'buyer_name' => $local ? ($input['buyer_name'] ?? null) : null,
                'dealer_id' => $local ? ($input['dealer_id'] ?? null) : null,
                'auction_site_id' => $local ? null : $input['auction_site_id'],
                'lot_no' => $local ? null : ($input['lot_no'] ?? null),
                'sale_price' => $sale['amount'],
                'sale_currency' => $sale['currency'],
                // P/L only when both prices are in the same currency (reference).
                'profit_loss' => $sameCurrency ? round((float) $sale['amount'] - (float) $record->purchase_price, 2) : null,
                'profit_loss_currency' => $sameCurrency ? $sale['currency'] : null,
                'sale_date' => $input['sale_date'],
                'recorded_by' => $user->id,
            ])->save();

            // Sold: out of the flow at stage 9; Partially Completed (or Fully,
            // once the internal claims are done) and archived.
            $now = now();
            StageHistory::close($car, StageCatalog::INSP_SHIP, $now);
            $car->forceFill([
                'current_stage' => StageCatalog::get(StageCatalog::COMPLETED)->number,
                'stage_entered_at' => $now,
            ])->save();
            $this->lifecycle->refresh($car, $user);

            $this->log($car, $user, 'inspection.sold', $record->profit_loss === null
                ? null
                : $record->profit_loss.' '.$record->profit_loss_currency);

            return $record;
        });
    }

    /**
     * The car, locked, at Insp & Ship with a failed inspection.
     */
    private function lockFailed(Car $car): Car
    {
        $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

        $open = $car->lifecycle_status === Car::LIFECYCLE_ACTIVE
            && StageRules::for(CarStateBuilder::for($car))->status(StageCatalog::INSP_SHIP) === StageRules::STATUS_CURRENT;

        if (! $open) {
            throw ValidationException::withMessages(['inspection' => __('inspection.not_open')]);
        }

        if ($car->inspection?->inspection_result !== StageRules::RESULT_FAILED) {
            throw ValidationException::withMessages(['inspection' => __('inspection.not_failed')]);
        }

        return $car;
    }

    private function openCycle(Car $car): RepairCycle
    {
        $cycle = $car->repairCycle;

        if ($car->inspection->repair_decision !== StageRules::DECISION_REPAIR || $cycle === null || ! $cycle->isOpen()) {
            throw ValidationException::withMessages(['repair' => __('inspection.no_open_repair')]);
        }

        return $cycle;
    }

    private function log(Car $car, User $user, string $field, ?string $value): void
    {
        $car->activityLogs()->create([
            'user_id' => $user->id,
            'type' => ActivityLog::TYPE_INSPECTION,
            'stage' => StageCatalog::INSP_SHIP,
            'field' => $field,
            'new_value' => $value,
        ]);
    }
}
