<?php

namespace App\Actions\Dispatch;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\DocumentDispatch;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Docs Dispatch records (PLAN.md 4.3; reference DocumentDispatchService):
 *
 * - record: papers sent to the customer, while Docs Dispatch is the car's
 *   current step. A courier dispatch needs its tracking number and is
 *   expected within 5 days, when Flow asks whether it arrived.
 * - receipt: the customer got it, or not (then it is followed up for
 *   another 5 days). Recorded any time while the car is active.
 */
class DocumentDispatches
{
    /**
     * @param  array{documents: list<string>, method: string, tracking_no?: string|null, sent_to?: string|null, dispatched_on: string}  $input
     */
    public function record(Car $car, array $input, User $user): DocumentDispatch
    {
        return DB::transaction(function () use ($car, $input, $user) {
            $car = Car::query()->lockForUpdate()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);

            $open = $car->lifecycle_status === Car::LIFECYCLE_ACTIVE
                && StageRules::for(CarStateBuilder::for($car))->status(StageCatalog::DOCS_DISPATCH) === StageRules::STATUS_CURRENT;

            if (! $open) {
                throw ValidationException::withMessages(['dispatch' => __('dispatch.not_open')]);
            }

            $courier = $input['method'] === DocumentDispatch::METHOD_COURIER;
            $on = Carbon::createFromFormat('Y-m-d', $input['dispatched_on'])->startOfDay();

            $dispatch = $car->dispatches()->create([
                'documents' => array_values(array_unique($input['documents'])),
                'method' => $input['method'],
                'tracking_no' => $input['tracking_no'] ?? null,
                'sent_to' => $input['sent_to'] ?? null,
                'dispatched_on' => $on,
                'expected_by' => $courier ? $on->copy()->addDays(DocumentDispatch::RECEIPT_DAYS) : null,
                'receipt_status' => DocumentDispatch::RECEIPT_PENDING,
                'dispatched_by' => $user->id,
            ]);

            $this->log($car, $user, 'dispatch.sent', implode(', ', $dispatch->documents), $input['method']);

            return $dispatch;
        });
    }

    public function receipt(DocumentDispatch $dispatch, bool $received, User $user): void
    {
        DB::transaction(function () use ($dispatch, $received, $user) {
            $dispatch = DocumentDispatch::query()->lockForUpdate()->findOrFail($dispatch->id);

            if ($dispatch->isReceived()) {
                throw ValidationException::withMessages(['receipt' => __('dispatch.already_received')]);
            }

            $dispatch->forceFill($received
                ? [
                    'receipt_status' => DocumentDispatch::RECEIPT_RECEIVED,
                    'receipt_confirmed_at' => now(),
                    'confirmed_by' => $user->id,
                ]
                : [
                    // Followed up: ask again in another 5 days.
                    'receipt_status' => DocumentDispatch::RECEIPT_NOT_RECEIVED,
                    'confirmed_by' => $user->id,
                    'expected_by' => now(config('flow.timezone'))->startOfDay()->addDays(DocumentDispatch::RECEIPT_DAYS),
                ])->save();

            $this->log($dispatch->car, $user, 'dispatch.receipt', implode(', ', $dispatch->documents), $dispatch->receipt_status);
        });
    }

    private function log(Car $car, User $user, string $field, string $documents, string $value): void
    {
        $car->activityLogs()->create([
            'user_id' => $user->id,
            'type' => ActivityLog::TYPE_DISPATCH,
            'stage' => StageCatalog::DOCS_DISPATCH,
            'field' => $field,
            'new_value' => $value,
            'message' => $documents,
        ]);
    }
}
