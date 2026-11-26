<?php

namespace App\Services\Flow\Query;

use App\Actions\Cars\Reopen;
use App\Actions\Cars\UpdateClaim;
use App\Models\ActivityLog;
use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\Comment;
use App\Models\Dealer;
use App\Models\Document;
use App\Models\DocumentDispatch;
use App\Models\InlandCompany;
use App\Models\InlandRequest;
use App\Models\PaymentEvent;
use App\Models\ReauctionRecord;
use App\Models\ReopenRequest;
use App\Models\RepairCycle;
use App\Models\StageHistory;
use App\Models\User;
use App\Models\Yard;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageFields;
use App\Services\Flow\StageRules;
use App\Support\CertificateExpiry;
use App\Support\DocumentCatalog;
use App\Support\InternalClaims;
use App\Support\StageCatalog;
use App\Support\WorkingDays;
use Illuminate\Support\Carbon;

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
            // Where completing the current stage takes the car, and what it skips.
            'completion' => $rules->currentStage() === null ? null : [
                'next' => $rules->nextAfter($stage->key),
                'skipped' => $rules->skippedAfter($stage->key),
            ],
            'history' => self::history($car),
            'activity' => self::activity($car),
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
            'closing' => self::closing($car, $rules),
            'documents' => self::documents($car, $rules),
            'comments' => self::comments($car),
            'inspectionFailure' => self::inspectionFailure($car),
            'dispatch' => self::dispatch($car, $rules),
            'payments' => self::payments($car),
            // Export Certificate expiry (design banner on Export Cert).
            'ecExpiry' => CertificateExpiry::summary($car->exportCert?->ec_expiry_date),
            'inland' => $stage->key === StageCatalog::INLAND || $car->inlandRequest !== null ? self::inland($car) : null,
        ];
    }

    /**
     * "Inspection failed · next action" (design `inspectionPanel()`): the
     * reason, the decision, the repair in play, every repair cycle with
     * the total cost, and the re-auction record. Null when the inspection
     * never failed.
     *
     * @return array<string, mixed>|null
     */
    private static function inspectionFailure(Car $car): ?array
    {
        $cycles = $car->repairCycles()->orderBy('cycle_number')->get();
        $reauction = $car->reauction?->loadMissing('dealer:id,name', 'auctionSite:id,name');
        $failed = $car->inspection?->inspection_result === StageRules::RESULT_FAILED;

        if (! $failed && $cycles->isEmpty() && $reauction === null) {
            return null;
        }

        $money = fn (?string $amount, ?string $currency) => $amount === null ? null : ['amount' => $amount, 'currency' => $currency];
        $costed = $cycles->whereNotNull('actual_cost');
        $currencies = $costed->pluck('actual_cost_currency')->unique();
        $live = $car->repairCycle;

        return [
            'failed' => $failed,
            'failReason' => $car->inspection?->fail_reason,
            'decision' => $car->inspection?->repair_decision,
            'cycle' => $live === null ? null : [
                'number' => $live->cycle_number,
                'status' => $live->status,
                'quotedCost' => $money($live->quoted_cost, $live->quoted_cost_currency),
                'actualCost' => $money($live->actual_cost, $live->actual_cost_currency),
                'repairDate' => $live->repair_date?->format('Y-m-d'),
                'notes' => $live->notes,
                'customerApproval' => $live->customer_approval,
                'awaitsReinspection' => $live->awaitsReinspection(),
            ],
            'cycles' => $cycles->map(fn (RepairCycle $cycle) => [
                'number' => $cycle->cycle_number,
                'status' => $cycle->status,
                'actualCost' => $money($cycle->actual_cost, $cycle->actual_cost_currency),
                'repairDate' => $cycle->repair_date?->format('Y-m-d'),
                'reInspectionResult' => $cycle->re_inspection_result,
                'reInspectionDate' => $cycle->re_inspection_date?->format('Y-m-d'),
            ])->values(),
            // Total only in one currency (reference totalActualRepairCost).
            'totalRepairCost' => $costed->isEmpty() || $currencies->count() > 1 ? null : [
                'amount' => number_format((float) $costed->sum('actual_cost'), 2, '.', ''),
                'currency' => $currencies->first(),
            ],
            'reauction' => $reauction === null ? null : [
                'status' => $reauction->status,
                'reason' => $reauction->reason,
                'saleMethod' => $reauction->sale_method,
                'buyer' => $reauction->buyer_name ?? $reauction->dealer?->name,
                'auctionSite' => $reauction->auctionSite?->name,
                'lotNo' => $reauction->lot_no,
                'purchasePrice' => $money($reauction->purchase_price, $reauction->purchase_currency),
                'salePrice' => $money($reauction->sale_price, $reauction->sale_currency),
                'profitLoss' => $money($reauction->profit_loss, $reauction->profit_loss_currency),
                'saleDate' => $reauction->sale_date?->format('Y-m-d'),
            ],
            // Choices for the sale dialog, only while the sale is still to record.
            'dealers' => $reauction?->status === ReauctionRecord::STATUS_REQUESTED
                ? Dealer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'auctionSites' => $reauction?->status === ReauctionRecord::STATUS_REQUESTED
                ? AuctionSite::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
        ];
    }

    /**
     * Chat tab (design `chatTab()`): threads oldest first, each with its
     * replies, and the names that can be @mentioned.
     *
     * @return array<string, mixed>
     */
    private static function comments(Car $car): array
    {
        $line = fn (Comment $c) => [
            'id' => $c->id,
            'userId' => $c->user_id,
            'user' => $c->user?->name,
            'body' => $c->body,
            'at' => $c->created_at->toIso8601String(),
        ];

        return [
            'threads' => $car->comments()->whereNull('parent_id')
                ->with(['user:id,name', 'replies.user:id,name'])->orderBy('id')->get()
                ->map(fn (Comment $c) => [...$line($c), 'replies' => $c->replies->map($line)->values()])
                ->values(),
            'people' => User::query()->whereNull('deactivated_at')->orderBy('name')->pluck('name'),
        ];
    }

    /**
     * Documents tab (design `docsTab()`): every file, newest first, the
     * important documents missing for where the car is, and the cover.
     *
     * @return array<string, mixed>
     */
    private static function documents(Car $car, StageRules $rules): array
    {
        $files = $car->documents()->with('uploader:id,name')->latest('version')->latest('id')->get();
        $url = fn (Document $doc) => route('cars.documents.show', ['car' => $car->id, 'document' => $doc->id]);
        $notApplicable = [
            'auction_document' => (bool) $car->exportCert?->ad_not_applicable,
            'export_certificate' => (bool) $car->exportCert?->ec_not_applicable,
        ];

        $missing = [];
        foreach (DocumentCatalog::importantFrom() as $type => $stage) {
            if ($rules->status($stage) !== StageRules::STATUS_LOCKED
                && ! $files->contains('type', $type) && ! ($notApplicable[$type] ?? false)) {
                $missing[] = $type;
            }
        }

        $cover = $files->firstWhere('is_cover', true);

        return [
            'files' => $files->map(fn (Document $doc) => [
                'id' => $doc->id,
                'type' => $doc->type,
                'name' => $doc->original_name,
                'mime' => $doc->mime,
                'size' => $doc->size,
                'version' => $doc->version,
                'isImage' => $doc->isImage(),
                'isCover' => $doc->is_cover,
                'typeChecked' => $doc->type_checked,
                'uploadedBy' => $doc->uploader?->name,
                'uploadedAt' => $doc->created_at->toIso8601String(),
                'url' => $url($doc),
            ])->values(),
            'types' => DocumentCatalog::types(),
            'important' => DocumentCatalog::important(),
            'multiple' => array_values(array_filter(DocumentCatalog::types(), [DocumentCatalog::class, 'multiple'])),
            'versioned' => array_values(array_filter(DocumentCatalog::types(), [DocumentCatalog::class, 'versioned'])),
            'missingImportant' => $missing,
            'coverUrl' => $cover ? $url($cover) : null,
            'maxMb' => intdiv((int) config('flow.upload_max_kilobytes'), 1024),
            'accept' => config('flow.upload_mimes'),
        ];
    }

    /**
     * Lifecycle: can the car be cancelled or released, why it was
     * cancelled, and the internal claims checklist (design "Claims and
     * fully-completed checklist") once the car reaches Completed.
     *
     * @return array<string, mixed>
     */
    private static function closing(Car $car, StageRules $rules): array
    {
        $atCompleted = $rules->status(StageCatalog::COMPLETED) !== StageRules::STATUS_LOCKED
            || $car->lifecycle_status !== Car::LIFECYCLE_ACTIVE;

        return [
            'cancellable' => $car->lifecycle_status === Car::LIFECYCLE_ACTIVE && StageCatalog::isCancellable((int) $car->current_stage),
            'releasable' => $car->lifecycle_status === Car::LIFECYCLE_CANCELLED
                && StageCatalog::isCancellable((int) ($car->cancelled_at_stage ?? $car->current_stage)),
            'cancel' => $car->lifecycle_status !== Car::LIFECYCLE_CANCELLED ? null : [
                'reason' => $car->cancel_reason,
                'note' => $car->cancel_note,
                'at' => $car->cancelled_at?->toIso8601String(),
                'stage' => $car->cancelled_at_stage === null ? null : StageCatalog::forNumber((int) $car->cancelled_at_stage)->key,
            ],
            'cancelReasons' => array_keys(config('flow.cancel_reasons')),
            // Ask to reopen: the latest completed stage, a request waiting, and who may decide.
            'reopen' => [
                'stage' => Reopen::latestCompleted($car),
                'pending' => ($pending = $car->reopenRequests()->where('status', ReopenRequest::PENDING)->with('requester:id,name')->first()) === null ? null : [
                    'id' => $pending->id,
                    'stage' => $pending->stage,
                    'reason' => $pending->reason,
                    'by' => $pending->requester?->name,
                    'at' => $pending->created_at->toIso8601String(),
                ],
                'canDecide' => (bool) auth()->user()?->isActiveAdmin(),
            ],
            'claims' => $atCompleted && $car->lifecycle_status !== Car::LIFECYCLE_CANCELLED
                ? [...InternalClaims::for($car)->summary(), 'editable' => UpdateClaim::open($car)]
                : null,
        ];
    }

    /**
     * Dispatch records (design `dispatchPanel()`): each dispatch, the
     * papers this car must send and whether they went, and what the
     * records add up to (sent to, last date, delivered). Null when Docs
     * Dispatch does not apply and nothing was sent.
     *
     * @return array<string, mixed>|null
     */
    /**
     * Payment history and whether a reversal holds BL Release (DECISIONS.md D1).
     *
     * @return array{reversalOpen: bool, reversalSince: string|null, status: string|null, percentage: int|null, events: list<array<string, mixed>>}
     */
    private static function payments(Car $car): array
    {
        $finance = $car->finance;

        return [
            'reversalOpen' => $finance?->reversal_open_at !== null,
            'reversalSince' => $finance?->reversal_open_at === null ? null : Carbon::parse($finance->reversal_open_at)->toIso8601String(),
            'status' => $finance?->payment_status,
            'percentage' => $finance?->payment_percentage,
            'events' => $car->paymentEvents()->with('user:id,name')->limit(50)->get()
                ->map(fn (PaymentEvent $e) => [
                    'id' => $e->id,
                    'kind' => $e->kind,
                    'before' => $e->status_before,
                    'after' => $e->status_after,
                    'percentage' => $e->percentage_after,
                    'reason' => $e->reason,
                    'user' => $e->user?->name,
                    'at' => $e->occurred_at->toIso8601String(),
                ])->values()->all(),
        ];
    }

    private static function dispatch(Car $car, StageRules $rules): ?array
    {
        $records = $car->dispatches()->orderBy('dispatched_on')->orderBy('id')->get();

        if (! $rules->applies(StageCatalog::DOCS_DISPATCH) && $records->isEmpty()) {
            return null;
        }

        // The papers the rules ask for (IC only when the car was inspected).
        $required = [];
        foreach ($rules->requirements(StageCatalog::DOCS_DISPATCH) as $key => $met) {
            if (str_starts_with($key, 'dispatch.') && $key !== 'dispatch.tracking_no') {
                $required[substr($key, strlen('dispatch.'))] = $met;
            }
        }

        $latest = $records->last();

        return [
            'records' => $records->map(fn (DocumentDispatch $dispatch) => [
                'id' => $dispatch->id,
                'documents' => $dispatch->documents,
                'method' => $dispatch->method,
                'trackingNo' => $dispatch->tracking_no,
                'sentTo' => $dispatch->sent_to,
                'dispatchedOn' => $dispatch->dispatched_on->format('Y-m-d'),
                'expectedBy' => $dispatch->expected_by?->format('Y-m-d'),
                'receipt' => $dispatch->receipt_status,
            ])->values(),
            'required' => $required,
            // Offered in "Record a dispatch": the required papers, plus the English EC.
            'choices' => array_values(array_filter(
                DocumentDispatch::DOCUMENTS,
                fn (string $doc) => array_key_exists($doc, $required) || $doc === 'english_ec',
            )),
            'sentTo' => $latest?->sent_to,
            'lastDate' => $latest?->dispatched_on->format('Y-m-d'),
            'delivered' => $records->isNotEmpty() && $records->every(fn (DocumentDispatch $d) => $d->isReceived()),
            'defaultSentTo' => $car->dealer?->name,
        ];
    }

    /**
     * The Inland request panel: the request in play and, while the car is
     * in Inland, the companies and yards to choose from.
     *
     * @return array<string, mixed>
     */
    private static function inland(Car $car): array
    {
        $request = $car->inlandRequest;
        $request?->loadMissing('company:id,name');

        return [
            'status' => InlandRequest::progressOf($request),
            'mode' => $request?->party_mode ?? InlandRequest::MODE_SAME,
            'companyId' => $request?->inland_company_id,
            'company' => $request?->company?->name,
            'senderName' => $request?->sender_name,
            'receiverName' => $request?->receiver_name,
            'notes' => $request?->notes,
            'requestedAt' => $request?->requested_at?->toIso8601String(),
            'replyDueAt' => $request?->reply_due_at?->toIso8601String(),
            'hoursSinceRequest' => $request === null ? null : (int) $request->requested_at->diffInHours(now(), true),
            'overdue' => $request?->isOverdue() ?? false,
            'receivedAt' => $request?->receiver_at?->toIso8601String(),
            'yardId' => $car->yard_id,
            'companies' => InlandCompany::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'yards' => Yard::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * Time in each stage (design "Time in each stage"), oldest first; the
     * open stretch counts up to today.
     *
     * @return list<array{stage: string, enteredAt: string, exitedAt: string|null, workingDays: int, target: int}>
     */
    private static function history(Car $car): array
    {
        return $car->stageHistory()->orderBy('entered_at')->orderBy('id')->get()
            ->map(fn (StageHistory $stretch) => [
                'stage' => $stretch->stage,
                'enteredAt' => $stretch->entered_at->toIso8601String(),
                'exitedAt' => $stretch->exited_at?->toIso8601String(),
                'workingDays' => $stretch->working_days ?? WorkingDays::between($stretch->entered_at, now()),
                'target' => StageCatalog::get($stretch->stage)->targetWorkingDays,
            ])
            ->all();
    }

    /**
     * The activity feed, newest first (the last 200 entries).
     *
     * @return list<array<string, mixed>>
     */
    private static function activity(Car $car): array
    {
        return $car->activityLogs()->with('user:id,name')->latest('created_at')->latest('id')->limit(200)->get()
            ->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'type' => $log->type,
                'stage' => $log->stage,
                'field' => $log->field,
                'old' => $log->old_value,
                'new' => $log->new_value,
                'message' => $log->message,
                'user' => $log->user?->name,
                'at' => $log->created_at->toIso8601String(),
            ])
            ->all();
    }
}
