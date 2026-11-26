<?php

namespace App\Services\Flow;

use App\Support\StageCatalog as S;

/**
 * The one rule engine for stages (PLAN.md 4.1–4.3): which stages apply to a
 * car, what each still needs, what blocks it, where the car goes next, and
 * how far along a stage is. The frontend shows its output; nothing else
 * re-implements these rules.
 *
 * Rules follow the reference app's StageCompletionService:
 * - Missing fields block completion. Missing documents don't (they start
 *   reminders instead), except the Japan side of Export Cert, which needs
 *   the Auction Document and Export Certificate files.
 * - Requirement keys read "<scope>.<field>": car.folder_no,
 *   car_sale.vehicle_check, inland.company_id, doc.auction_document,
 *   dispatch.export_certificate …
 *
 * Stored values use plain keys (yes/no, fully_paid, courier …); the UI
 * translates them.
 */
final class StageRules
{
    public const YES = 'yes';

    public const NO = 'no';

    public const FULLY_PAID = 'fully_paid';

    public const RECEIVED = 'received';

    public const RESULT_PASS = 'pass';

    public const RESULT_FAILED = 'failed';

    public const DECISION_REPAIR = 'repair';

    public const DECISION_REAUCTION = 're_auction';

    public const METHOD_COURIER = 'courier';

    public const METHOD_EMAIL = 'email_whatsapp';

    public const METHOD_SURRENDER = 'surrender';

    public const PARTY_SEPARATE = 'separate_parties';

    // Blocker codes (the UI explains each).
    public const BLOCK_NOT_FULLY_PAID = 'finance_not_fully_paid';

    /** A payment was reversed after Fully Paid and is not resolved (DECISIONS.md D1). */
    public const BLOCK_PAYMENT_REVERSED = 'payment_reversed';

    public const BLOCK_REAUCTION_CHOSEN = 'reauction_chosen';

    public const BLOCK_REINSPECTION_FAILED = 're_inspection_failed';

    public const BLOCK_REAUCTION_IN_PROGRESS = 'reauction_in_progress';

    public const STATUS_DONE = 'done';

    public const STATUS_CURRENT = 'current';

    public const STATUS_LOCKED = 'locked';

    public const STATUS_SKIPPED = 'skipped';

    public function __construct(private readonly CarState $car) {}

    public static function for(CarState $car): self
    {
        return new self($car);
    }

    /**
     * Does this stage apply to the car at all? Conditional stages are
     * skipped otherwise. After a re-auction sale only Completed is left.
     */
    public function applies(string $stage): bool
    {
        if ($this->car->reauction === CarState::REAUCTION_SOLD) {
            return $this->car->isCompleted($stage) || $stage === S::COMPLETED;
        }

        return match (S::get($stage)->condition) {
            S::WHEN_INSPECTION => $this->car->field(S::CAR_SALE, 'inspection_required') === self::YES,
            S::WHEN_ACCESSORIES => $this->car->field(S::CAR_SALE, 'accessories_required') === self::YES,
            S::WHEN_DISPATCH => $this->car->field(S::BL_RELEASE, 'bl_dispatch_method') !== self::METHOD_SURRENDER,
            default => true,
        };
    }

    /**
     * The stages this car goes through, in order.
     *
     * @return list<string>
     */
    public function path(): array
    {
        return array_values(array_filter(S::keys(), fn (string $stage) => $this->applies($stage)));
    }

    /**
     * The first stage on the path not yet completed (null once all are).
     */
    public function currentStage(): ?string
    {
        foreach ($this->path() as $stage) {
            if (! $this->car->isCompleted($stage)) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * The car's current_stage number. Inland keeps the car at Data Entry (1);
     * a car through every stage stays at Completed (9).
     */
    public function currentNumber(): int
    {
        $current = $this->currentStage();

        if ($current === null) {
            return S::get(S::COMPLETED)->number;
        }

        return S::get($current)->number ?? S::get(S::DATA_ENTRY)->number;
    }

    /**
     * Where the car goes once `$stage` is completed: the next stage on its
     * path (null after Completed).
     */
    public function nextAfter(string $stage): ?string
    {
        $keys = S::keys();
        $from = array_search($stage, $keys, true);

        foreach (array_slice($keys, $from + 1) as $key) {
            if ($this->applies($key)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Stages skipped between `$stage` and the next one (for "skipping X,
     * which does not apply").
     *
     * @return list<string>
     */
    public function skippedAfter(string $stage): array
    {
        $keys = S::keys();
        $from = array_search($stage, $keys, true);
        $next = $this->nextAfter($stage);
        $to = $next === null ? count($keys) : array_search($next, $keys, true);

        return array_values(array_filter(
            array_slice($keys, $from + 1, $to - $from - 1),
            fn (string $key) => ! $this->applies($key),
        ));
    }

    /**
     * done, current, locked (not reached yet, or held by a re-auction) or
     * skipped (does not apply).
     */
    public function status(string $stage): string
    {
        if (! $this->applies($stage)) {
            return self::STATUS_SKIPPED;
        }

        if ($this->car->isCompleted($stage)) {
            return self::STATUS_DONE;
        }

        if ($this->car->reauction === CarState::REAUCTION_IN_PROGRESS && $stage !== S::INSP_SHIP) {
            return self::STATUS_LOCKED;
        }

        return $stage === $this->currentStage() ? self::STATUS_CURRENT : self::STATUS_LOCKED;
    }

    /**
     * Every requirement of a stage and whether it is met.
     *
     * @return array<string, bool>
     */
    public function requirements(string $stage): array
    {
        if (! $this->applies($stage)) {
            return [];
        }

        return match ($stage) {
            S::CAR_SALE => $this->carSale(),
            S::DATA_ENTRY => $this->dataEntry(),
            S::INLAND => $this->inland(),
            S::EXPORT_CERT => [...$this->exportCertJapanSide(), ...$this->exportCertPakistanSide()],
            S::INSP_SHIP => $this->inspShip(),
            S::FORWARDER => $this->forwarder(),
            S::FINANCE => $this->finance(),
            S::BL_RELEASE => $this->blRelease(),
            S::DOCS_DISPATCH => $this->docsDispatch(),
            S::ACCESSORIES => $this->accessories(),
            S::COMPLETED => $this->completed(),
        };
    }

    /**
     * What still blocks completion, in the order to fill it.
     *
     * @return list<string>
     */
    public function missing(string $stage): array
    {
        return array_keys(array_filter($this->requirements($stage), fn (bool $met) => ! $met));
    }

    /**
     * Expected documents not uploaded yet. These never block completion; a
     * stage completed without them starts reminders.
     *
     * @return list<string>
     */
    public function missingDocuments(string $stage): array
    {
        $expected = match ($stage) {
            S::CAR_SALE => ['proforma_invoice'],
            S::DATA_ENTRY => ['auction_sheet', 'auction_invoice'],
            S::INLAND => ['yard_pictures'],
            S::EXPORT_CERT => ['english_ec'],
            S::INSP_SHIP => $this->inspectionApplied() && ! $this->reinspectionDeclined() ? ['inspection_certificate'] : [],
            S::FORWARDER => ['copy_bl', 'shipping_invoice', 'ed_document'],
            S::BL_RELEASE => ['original_bl'],
            default => [],
        };

        if (! $this->applies($stage)) {
            return [];
        }

        // Accepted stand-ins: a commercial invoice for the shipping invoice,
        // a surrendered BL for the original.
        $alternatives = ['shipping_invoice' => 'commercial_invoice', 'original_bl' => 'bl_surrendered'];

        return array_values(array_map(
            fn (string $type) => "doc.{$type}",
            array_filter($expected, fn (string $type) => ! $this->car->hasDocument($type)
                && ! (isset($alternatives[$type]) && $this->car->hasDocument($alternatives[$type]))),
        ));
    }

    /**
     * What stops completion beyond missing fields.
     *
     * @return list<string>
     */
    public function blockers(string $stage): array
    {
        $blockers = [];

        if ($this->car->reauction === CarState::REAUCTION_IN_PROGRESS && $stage !== S::INSP_SHIP) {
            $blockers[] = self::BLOCK_REAUCTION_IN_PROGRESS;
        }

        if ($stage === S::BL_RELEASE && $this->car->field(S::FINANCE, 'reversal_open_at') !== null) {
            $blockers[] = self::BLOCK_PAYMENT_REVERSED;
        } elseif ($stage === S::BL_RELEASE && ! $this->fullyPaid()) {
            $blockers[] = self::BLOCK_NOT_FULLY_PAID;
        }

        if ($stage === S::INSP_SHIP && $this->inspectionFailed()) {
            $decision = $this->car->field(S::INSP_SHIP, 'repair_decision');

            if ($decision === self::DECISION_REAUCTION) {
                $blockers[] = self::BLOCK_REAUCTION_CHOSEN;
            } elseif ($decision === self::DECISION_REPAIR
                && $this->car->field(S::INSP_SHIP, 're_inspection_result') === self::RESULT_FAILED) {
                $blockers[] = self::BLOCK_REINSPECTION_FAILED;
            }
        }

        return $blockers;
    }

    public function canComplete(string $stage): bool
    {
        return $this->status($stage) === self::STATUS_CURRENT
            && $this->missing($stage) === []
            && $this->blockers($stage) === [];
    }

    /**
     * Share of a stage's requirements met, 0–100 (100 when it has none).
     */
    public function progress(string $stage): int
    {
        $requirements = $this->requirements($stage);

        if ($requirements === []) {
            return 100;
        }

        return (int) floor(100 * count(array_filter($requirements)) / count($requirements));
    }

    /**
     * One summary per stage, in path order: what the car drawer's stepper and
     * "What to do now" card will show.
     *
     * @return list<array{key: string, status: string, missing: list<string>, documents: list<string>, blockers: list<string>, met: int, total: int, progress: int, canComplete: bool}>
     */
    public function report(): array
    {
        return array_map(function (string $stage) {
            $requirements = $this->requirements($stage);

            return [
                'key' => $stage,
                'status' => $this->status($stage),
                'missing' => $this->missing($stage),
                'documents' => $this->missingDocuments($stage),
                'blockers' => $this->blockers($stage),
                'met' => count(array_filter($requirements)),
                'total' => count($requirements),
                'progress' => $this->progress($stage),
                'canComplete' => $this->canComplete($stage),
            ];
        }, S::keys());
    }

    /**
     * Pakistan-side Export Cert fields open only after the Japan side.
     */
    public function japanSideComplete(): bool
    {
        return ! in_array(false, $this->exportCertJapanSide(), true);
    }

    // --- Requirements per stage ------------------------------------------

    /** @return array<string, bool> */
    private function carSale(): array
    {
        return [
            ...$this->filled(S::CAR_SALE, ['vehicle_check', 'import_rule', 'inspection_required', 'accessories_required']),
            'car_sale.customer_approval' => $this->car->field(S::CAR_SALE, 'customer_approval') === true,
            ...$this->filled(S::CAR_SALE, ['auction_payment']),
            'car_sale.car_purchased' => $this->car->field(S::CAR_SALE, 'car_purchased') === true,
        ];
    }

    /** @return array<string, bool> */
    private function dataEntry(): array
    {
        // Model is optional (reference). Destination port, not the port of
        // loading, is required here (PLAN.md conflict C12).
        return $this->carFilled([
            'folder_no', 'purchase_date', 'auction_site_id', 'destination_port_id',
            'make_id', 'chassis_no', 'purchase_price', 'shipping_agent_id',
        ]);
    }

    /** @return array<string, bool> */
    private function inland(): array
    {
        $requirements = [
            ...$this->carFilled(['purchase_source']),
            'inland.company_id' => $this->present($this->car->inland['company_id'] ?? null),
            'inland.requested_at' => $this->present($this->car->inland['requested_at'] ?? null),
        ];

        if (($this->car->inland['party_mode'] ?? null) === self::PARTY_SEPARATE) {
            $requirements['inland.sender_name'] = $this->present($this->car->inland['sender_name'] ?? null);
            $requirements['inland.receiver_name'] = $this->present($this->car->inland['receiver_name'] ?? null);
        }

        $requirements['inland.receiver_at'] = $this->present($this->car->inland['receiver_at'] ?? null);
        $requirements['car.yard_id'] = $this->present($this->car->carField('yard_id'));

        return $requirements;
    }

    /** @return array<string, bool> */
    private function exportCertJapanSide(): array
    {
        return [
            'car.has_shaken' => $this->car->carField('has_shaken') !== null,
            ...$this->filled(S::EXPORT_CERT, ['ad_received_date']),
            'doc.auction_document' => $this->car->hasDocument('auction_document')
                || $this->car->field(S::EXPORT_CERT, 'ad_not_applicable') === true,
            ...$this->filled(S::EXPORT_CERT, ['issue_ec_date', 'ec_expiry_date']),
            'doc.export_certificate' => $this->car->hasDocument('export_certificate')
                || $this->car->field(S::EXPORT_CERT, 'ec_not_applicable') === true,
        ];
    }

    /** @return array<string, bool> */
    private function exportCertPakistanSide(): array
    {
        return $this->filled(S::EXPORT_CERT, ['share_ec', 'english_ec', 'in_land_transport']);
    }

    /** @return array<string, bool> */
    private function inspShip(): array
    {
        $apply = $this->car->field(S::INSP_SHIP, 'apply_inspection');

        if ($apply === null) {
            return ['insp_ship.apply_inspection' => false];
        }

        if ($apply === false) {
            return ['insp_ship.apply_inspection' => true];
        }

        $requirements = $this->filled(S::INSP_SHIP, [
            'inspection_company_id', 'inspection_date', 'inspection_result', 'booking_status',
        ]);

        if (! $this->inspectionFailed()) {
            return [...$requirements, ...$this->filled(S::INSP_SHIP, ['ic_issue_date'])];
        }

        $requirements = [...$requirements, ...$this->filled(S::INSP_SHIP, ['fail_reason', 'repair_decision'])];

        if ($this->car->field(S::INSP_SHIP, 'repair_decision') !== self::DECISION_REPAIR) {
            return $requirements;
        }

        $approval = $this->car->field(S::INSP_SHIP, 're_inspection_customer_approval');

        if ($approval === null) {
            return [...$requirements, 'insp_ship.re_inspection_customer_approval' => false];
        }

        // Customer declined re-inspection: the repair invoice instead, no IC.
        if ($approval === self::NO) {
            return [...$requirements, 'doc.repair_invoice' => $this->car->hasDocument('repair_invoice')];
        }

        $requirements['insp_ship.re_inspection_requested'] = $this->car->field(S::INSP_SHIP, 're_inspection_requested') === true;

        return [
            ...$requirements,
            ...$this->filled(S::INSP_SHIP, ['re_inspection_cost', 're_inspection_date', 're_inspection_result']),
            ...($this->car->field(S::INSP_SHIP, 're_inspection_result') === self::RESULT_PASS
                ? $this->filled(S::INSP_SHIP, ['ic_issue_date'])
                : []),
        ];
    }

    /** @return array<string, bool> */
    private function forwarder(): array
    {
        return [
            ...$this->filled(S::FORWARDER, [
                'request_consignee_detail', 'consignee_name', 'consignee_phone', 'consignee_address',
                'company_email', 'incorporate_cost', 'bl_copy_status', 'review_consignee_details',
                'shipping_invoice_status', 'vessel_name', 'etd', 'eta',
            ]),
            'forwarder.car_boarded' => $this->car->field(S::FORWARDER, 'car_boarded') === true,
            'forwarder.export_document' => $this->car->field(S::FORWARDER, 'export_document') === true,
        ];
    }

    /** @return array<string, bool> */
    private function finance(): array
    {
        return [
            'finance.share_final_invoice' => $this->car->field(S::FINANCE, 'share_final_invoice') === true,
            'finance.payment_status' => $this->fullyPaid(),
            'finance.send_docs_approval' => $this->car->field(S::FINANCE, 'send_docs_approval') === true,
        ];
    }

    /** @return array<string, bool> */
    private function blRelease(): array
    {
        $requirements = $this->filled(S::BL_RELEASE, ['bl_dispatch_method', 'bl_delivery_status']);

        if ($this->car->field(S::BL_RELEASE, 'bl_dispatch_method') === self::METHOD_COURIER) {
            $requirements = [...$requirements, ...$this->filled(S::BL_RELEASE, ['bl_courier_tracking_id'])];
        }

        return $requirements;
    }

    /**
     * Satisfied by the dispatch records (the only source of truth): EC and
     * BL sent, IC too if the car was inspected, and a tracking number on
     * every courier dispatch.
     *
     * @return array<string, bool>
     */
    private function docsDispatch(): array
    {
        $sent = array_merge(...array_map(
            fn (array $dispatch) => $dispatch['documents'] ?? [],
            $this->car->dispatches ?: [[]],
        ));

        $documents = ['export_certificate', 'original_bl'];

        if ($this->inspectionApplied()) {
            $documents[] = 'inspection_certificate';
        }

        $requirements = [];

        foreach ($documents as $document) {
            $requirements["dispatch.{$document}"] = in_array($document, $sent, true);
        }

        $courierWithoutTracking = array_filter(
            $this->car->dispatches,
            fn (array $dispatch) => ($dispatch['method'] ?? null) === self::METHOD_COURIER
                && ! $this->present($dispatch['tracking_no'] ?? null),
        );

        $requirements['dispatch.tracking_no'] = $this->car->dispatches !== [] && $courierWithoutTracking === [];

        return $requirements;
    }

    /** @return array<string, bool> */
    private function accessories(): array
    {
        $required = $this->car->field(S::ACCESSORIES, 'acc_required');

        if ($required === null) {
            return ['accessories.acc_required' => false];
        }

        if ($required === false) {
            return ['accessories.acc_required' => true];
        }

        return $this->filled(S::ACCESSORIES, ['dispatch_date', 'tracking_no', 'cost']);
    }

    /** @return array<string, bool> */
    private function completed(): array
    {
        return [
            ...$this->filled(S::COMPLETED, ['recycle_fee', 'recycle_app_date']),
            // Received, not just answered (reference recycleClaimFieldsComplete).
            'completed.recycle_payment_received' => $this->car->field(S::COMPLETED, 'recycle_payment_received') === self::RECEIVED,
        ];
    }

    // --- Helpers ------------------------------------------------------------

    private function fullyPaid(): bool
    {
        return $this->car->field(S::FINANCE, 'payment_status') === self::FULLY_PAID;
    }

    private function inspectionApplied(): bool
    {
        return $this->applies(S::INSP_SHIP) && $this->car->field(S::INSP_SHIP, 'apply_inspection') === true;
    }

    private function inspectionFailed(): bool
    {
        return $this->car->field(S::INSP_SHIP, 'inspection_result') === self::RESULT_FAILED;
    }

    private function reinspectionDeclined(): bool
    {
        return $this->inspectionFailed()
            && $this->car->field(S::INSP_SHIP, 'repair_decision') === self::DECISION_REPAIR
            && $this->car->field(S::INSP_SHIP, 're_inspection_customer_approval') === self::NO;
    }

    private function present(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, bool>
     */
    private function filled(string $stage, array $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            $result["{$stage}.{$field}"] = $this->present($this->car->field($stage, $field));
        }

        return $result;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, bool>
     */
    private function carFilled(array $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            $result["car.{$field}"] = $this->present($this->car->carField($field));
        }

        return $result;
    }
}
