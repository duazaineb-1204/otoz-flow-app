<?php

namespace App\Services\Flow;

use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\InspectionCompany;
use App\Models\Make;
use App\Models\Port;
use App\Models\ShippingAgent;
use App\Models\Yard;
use App\Support\StageCatalog as S;
use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The fields people fill on each stage (design `STAGES[].f`), with the
 * values the reference allows. Keys match StageRules' requirement keys
 * ("<scope>.<field>"): scope `car` is a column on `cars`, any other scope
 * is that stage's table. The Stage work tab, the edit endpoint and its
 * validation all read this list.
 *
 * Types:
 *   select     one of `options` (plain keys, translated in the UI)
 *   yesno      'yes' / 'no' (stored as text)
 *   bool       Yes / No stored as true / false
 *   check      a tick (true / false)
 *   date, text, textarea, email, number
 *   money      amount plus currency (column `<field>_currency`, or `currency`)
 *   lookup     an id from a reference list (`source`)
 *   identity   shown here, changed through Edit identity
 *
 * `when` hides a field until it applies; `group` splits Export Cert into
 * the Japan and Pakistan sides (Pakistan opens after Japan).
 *
 * Inland requests, inspection failure and dispatch records have their own
 * panels, so only their plain fields are here.
 */
final class StageFields
{
    public const YES_NO = ['yes', 'no'];

    /** Stage key => relation on Car holding that stage's row. */
    /** Insp & Ship fields fixed once repair or re-auction is chosen. */
    public const FIXED_ONCE_DECIDED = ['insp_ship.apply_inspection', 'insp_ship.inspection_result', 'insp_ship.fail_reason'];

    public const RELATIONS = [
        S::CAR_SALE => 'carSale',
        S::EXPORT_CERT => 'exportCert',
        S::INSP_SHIP => 'inspection',
        S::FORWARDER => 'forwarder',
        S::FINANCE => 'finance',
        S::BL_RELEASE => 'blRelease',
        S::ACCESSORIES => 'accessoriesStage',
        S::COMPLETED => 'closing',
    ];

    /** @var array<string, list<array<string, mixed>>>|null */
    private static ?array $definitions = null;

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public static function definitions(): array
    {
        return self::$definitions ??= self::build();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function forStage(string $stage): array
    {
        return self::definitions()[$stage] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function find(string $stage, string $key): array
    {
        foreach (self::forStage($stage) as $field) {
            if ($field['key'] === $key) {
                return $field;
            }
        }

        throw new InvalidArgumentException("Unknown field [{$key}] on stage [{$stage}].");
    }

    /**
     * Whether a field shows for this car right now.
     *
     * @param  array<string, mixed>  $field
     */
    public static function visible(array $field, CarState $state): bool
    {
        return ! isset($field['when']) || ($field['when'])($state);
    }

    /**
     * Why a field can't be edited now, or null when it can. A stage opens
     * for editing while it is the current one (completed stages need a
     * reopen; later ones wait); BL Release also waits for full payment, and
     * the Pakistan side of Export Cert for the Japan side.
     *
     * @param  array<string, mixed>  $field
     */
    public static function lockReason(array $field, string $stage, Car $car, StageRules $rules, CarState $state): ?string
    {
        return match (true) {
            // Closed cars are read-only, except the recycle claim of a car sold
            // at re-auction, which still closes at Completed (Partially Completed).
            $car->lifecycle_status !== Car::LIFECYCLE_ACTIVE
                && ! ($car->lifecycle_status === Car::LIFECYCLE_PARTIAL && $stage === S::COMPLETED) => 'car_closed',
            $field['type'] === 'identity' => 'identity',
            $rules->status($stage) !== StageRules::STATUS_CURRENT => 'stage_'.$rules->status($stage),
            // Open, but only through "Set by hand" (the reason is required).
            $field['type'] === 'payment' => 'payment_by_hand',
            in_array(StageRules::BLOCK_NOT_FULLY_PAID, $rules->blockers($stage), true) => 'not_fully_paid',
            ($field['group'] ?? null) === 'pk' && ! $rules->japanSideComplete() => 'japan_side_first',
            // The failure is being worked (repair or re-auction): its facts stay as they were.
            in_array($field['key'], self::FIXED_ONCE_DECIDED, true)
                && $state->field(S::INSP_SHIP, 'repair_decision') !== null => 'inspection_decided',
            ! self::visible($field, $state) => 'hidden',
            default => null,
        };
    }

    /**
     * The payment as Finance shows it: status, percentage, and whether it
     * was set by hand (why, when).
     *
     * @return array{status: string|null, percentage: int|null, source: string|null, reason: string|null, setAt: string|null}
     */
    private static function payment(?Model $finance): array
    {
        return [
            'status' => $finance?->getAttribute('payment_status'),
            'percentage' => $finance?->getAttribute('payment_percentage'),
            'source' => $finance?->getAttribute('payment_source'),
            'reason' => $finance?->getAttribute('payment_reason'),
            'setAt' => $finance?->getAttribute('payment_set_at')?->toIso8601String(),
        ];
    }

    /**
     * Every stage's fields for one car, as the Stage work tab draws them.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function forCar(Car $car, StageRules $rules, CarState $state): array
    {
        $result = [];

        foreach (self::definitions() as $stage => $fields) {
            foreach ($fields as $field) {
                $owner = StageFields::owner($car, $field);
                $value = CarStateBuilder::values($owner, [self::column($field)])[self::column($field)];

                $result[$stage][] = [
                    'key' => $field['key'],
                    'type' => $field['type'],
                    'group' => $field['group'] ?? null,
                    'value' => match ($field['type']) {
                        'money' => $value === null ? null : ['amount' => $value, 'currency' => $owner->getAttribute(self::currencyColumn($field))],
                        'payment' => self::payment($owner),
                        default => $value,
                    },
                    'options' => self::options($field, $car),
                    'visible' => self::visible($field, $state),
                    'lock' => self::lockReason($field, $stage, $car, $rules, $state),
                ];
            }
        }

        return $result;
    }

    /**
     * The model a field is stored on, creating the stage row when missing.
     *
     * @param  array<string, mixed>  $field
     */
    public static function owner(Car $car, array $field): Model
    {
        [$scope] = explode('.', $field['key'], 2);

        if ($scope === 'car') {
            return $car;
        }

        $relation = self::RELATIONS[$scope];

        return $car->{$relation} ?? $car->{$relation}()->make();
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public static function column(array $field): string
    {
        return explode('.', $field['key'], 2)[1];
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public static function currencyColumn(array $field): string
    {
        return $field['currency'] ?? self::column($field).'_currency';
    }

    /**
     * Choices for select and lookup fields, as [{value, label}]. Lookups
     * list active entries plus the car's current one, even if switched off.
     *
     * @param  array<string, mixed>  $field
     * @return list<array{value: int|string, label: string}>
     */
    public static function options(array $field, Car $car): array
    {
        if ($field['type'] === 'select') {
            return array_map(fn ($value) => ['value' => $value, 'label' => (string) $value], $field['options']);
        }

        if ($field['type'] !== 'lookup') {
            return [];
        }

        $current = self::owner($car, $field)->getAttribute(self::column($field));

        return ($field['source'])($car)
            ->where(fn ($query) => $query->where('is_active', true)->when($current, fn ($q) => $q->orWhere('id', $current)))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Model $entry) => ['value' => $entry->getKey(), 'label' => $entry->getAttribute('name')])
            ->all();
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private static function build(): array
    {
        $select = fn (string $key, array $options, array $extra = []) => ['key' => $key, 'type' => 'select', 'options' => $options, ...$extra];
        $type = fn (string $key, string $type, array $extra = []) => ['key' => $key, 'type' => $type, ...$extra];
        $lookup = fn (string $key, Closure $source, array $extra = []) => ['key' => $key, 'type' => 'lookup', 'source' => $source, ...$extra];

        $inspected = fn (CarState $s) => $s->field(S::INSP_SHIP, 'apply_inspection') === true;
        $sendingAccessories = fn (CarState $s) => $s->field(S::ACCESSORIES, 'acc_required') === true;

        return [
            S::CAR_SALE => [
                $select('car_sale.vehicle_check', ['yes', 'same_match', 'no']),
                $select('car_sale.import_rule', ['pending', 'verified', 'issues_found']),
                $type('car_sale.inspection_required', 'yesno'),
                $type('car_sale.accessories_required', 'yesno'),
                $type('car_sale.customer_approval', 'check'),
                $select('car_sale.proforma_invoice', ['pending', 'sent', 'not_sent']),
                $select('car_sale.auction_payment', ['pending', 'invoice_paid']),
                $type('car_sale.car_purchased', 'check'),
            ],
            S::DATA_ENTRY => [
                $type('car.folder_no', 'identity'),
                $type('car.purchase_date', 'date'),
                $lookup('car.auction_site_id', fn () => AuctionSite::query()),
                $lookup('car.destination_port_id', fn (Car $car) => Port::query()
                    ->where('kind', Port::KIND_DESTINATION)
                    ->when($car->destination_country_id, fn ($q, $country) => $q->where('country_id', $country))),
                $lookup('car.make_id', fn () => Make::query()),
                $lookup('car.car_model_id', fn (Car $car) => CarModel::query()->where('make_id', $car->make_id)),
                $type('car.chassis_no', 'identity'),
                $type('car.purchase_price', 'money', ['currency' => 'purchase_currency']),
                $lookup('car.shipping_agent_id', fn () => ShippingAgent::query()),
                $type('car.lot_no', 'text', ['max' => 40]),
                $type('car.pos_no', 'text', ['max' => 40]),
            ],
            // Inland's request itself is worked from its panel (InlandController).
            S::INLAND => [
                $select('car.purchase_source', array_keys(config('flow.purchase_sources'))),
                $lookup('car.yard_id', fn () => Yard::query()),
            ],
            S::EXPORT_CERT => [
                $type('car.has_shaken', 'bool', ['group' => 'jp']),
                $type('export_cert.ad_received_date', 'date', ['group' => 'jp', 'notFuture' => true]),
                // No Auction Document / EC file for this car (reference "Not Applicable").
                $type('export_cert.ad_not_applicable', 'check', ['group' => 'jp']),
                $type('export_cert.issue_ec_date', 'date', ['group' => 'jp', 'notFuture' => true, 'before' => 'export_cert.ec_expiry_date']),
                $type('export_cert.ec_expiry_date', 'date', ['group' => 'jp', 'after' => 'export_cert.issue_ec_date']),
                $type('export_cert.ec_not_applicable', 'check', ['group' => 'jp']),
                $select('export_cert.share_ec', ['shared', 'not_shared'], ['group' => 'pk']),
                $select('export_cert.english_ec', ['done', 'not_yet', 'no_need'], ['group' => 'pk']),
                $select('export_cert.in_land_transport', ['not_yet', 'in_progress', 'done'], ['group' => 'pk']),
                $select('export_cert.insurance_status', ['in_progress', 'claimed', 'cancelled'], ['group' => 'insurance']),
                $type('export_cert.insurer', 'text', ['max' => 80, 'group' => 'insurance']),
                $type('export_cert.refund_amount', 'money', ['currency' => 'refund_currency', 'group' => 'insurance']),
                $type('export_cert.application_id', 'text', ['max' => 60, 'group' => 'insurance']),
            ],
            S::INSP_SHIP => [
                $type('insp_ship.apply_inspection', 'bool'),
                $lookup('insp_ship.inspection_company_id', fn () => InspectionCompany::query(), ['when' => $inspected]),
                $type('insp_ship.inspection_date', 'date', ['when' => $inspected]),
                $select('insp_ship.inspection_result', ['pass', 'failed'], ['when' => $inspected]),
                $type('insp_ship.fail_reason', 'textarea', [
                    'max' => 2000,
                    'when' => fn (CarState $s) => $inspected($s) && $s->field(S::INSP_SHIP, 'inspection_result') === 'failed',
                ]),
                $type('insp_ship.ic_issue_date', 'date', ['when' => $inspected]),
                $select('insp_ship.ic_validity_months', [1, 3, 6], ['when' => $inspected]),
                $select('insp_ship.booking_status', ['requested', 'confirmed', 'cancelled'], ['when' => $inspected]),
            ],
            S::FORWARDER => [
                $select('forwarder.request_consignee_detail', ['email_sent', 'waiting', 'provided']),
                $type('forwarder.consignee_name', 'text', ['max' => 255]),
                $type('forwarder.consignee_phone', 'text', ['max' => 40]),
                $type('forwarder.consignee_id', 'text', ['max' => 60]),
                $type('forwarder.consignee_address', 'textarea', ['max' => 1000]),
                $type('forwarder.company_name', 'text', ['max' => 255]),
                $type('forwarder.company_email', 'email', ['max' => 255]),
                $select('forwarder.incorporate_cost', ['done', 'not_yet']),
                $select('forwarder.bl_copy_status', ['received', 'not_received']),
                $type('forwarder.bl_copy_issue_date', 'date', ['notFuture' => true]),
                $select('forwarder.review_consignee_details', ['approved', 'correction_needed']),
                $select('forwarder.shipping_invoice_status', ['requested', 'received']),
                $type('forwarder.vessel_name', 'text', ['max' => 80]),
                $lookup('car.load_port_id', fn () => Port::query()->where('kind', Port::KIND_LOAD)),
                $type('forwarder.etd', 'date', ['before' => 'forwarder.eta']),
                $type('forwarder.eta', 'date', ['after' => 'forwarder.etd']),
                $type('forwarder.car_boarded', 'check'),
                $type('forwarder.export_document', 'check'),
            ],
            S::FINANCE => [
                $type('finance.share_final_invoice', 'check'),
                // Read-only here: set through "Set by hand" (PaymentController).
                $type('finance.payment_status', 'payment'),
                $type('finance.send_docs_approval', 'check'),
            ],
            S::BL_RELEASE => [
                $select('bl_release.bl_dispatch_method', ['courier', 'email_whatsapp', 'surrender']),
                $type('bl_release.bl_courier_tracking_id', 'text', [
                    'max' => 60,
                    'when' => fn (CarState $s) => $s->field(S::BL_RELEASE, 'bl_dispatch_method') === 'courier',
                ]),
                $select('bl_release.bl_delivery_status', ['dispatched', 'delivered', 'surrendered']),
                $type('bl_release.dispatch_date', 'date', ['notFuture' => true]),
            ],
            S::ACCESSORIES => [
                $type('accessories.acc_required', 'bool'),
                $type('accessories.dispatch_date', 'date', ['when' => $sendingAccessories, 'notFuture' => true]),
                $type('accessories.tracking_no', 'text', ['max' => 60, 'when' => $sendingAccessories]),
                $type('accessories.cost', 'money', ['when' => $sendingAccessories]),
            ],
            S::COMPLETED => [
                $type('completed.recycle_fee', 'money'),
                $type('completed.recycle_app_date', 'date', ['notFuture' => true]),
                $select('completed.recycle_app_status', ['not_started', 'in_progress', 'submitted', 'completed']),
                $select('completed.recycle_payment_received', ['pending', 'received']),
            ],
        ];
    }
}
