<?php

namespace App\Models;

use Database\Factories\CarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A car (folder) moving through the stages (PLAN.md 3.3). Workflow and
 * lifecycle columns are not fillable: only the stage and lifecycle actions
 * change them.
 */
#[Fillable([
    'folder_no', 'reference_no', 'chassis_no', 'lot_no', 'pos_no',
    'make_id', 'car_model_id', 'model_code', 'registration_year', 'manufacture_month', 'mileage_km',
    'engine_cc', 'fuel_type', 'transmission', 'steering', 'drive', 'exterior_colour', 'interior_colour',
    'doors', 'seats',
    'dealer_id', 'destination_country_id', 'destination_port_id', 'load_port_id', 'auction_site_id',
    'shipping_agent_id', 'yard_id', 'purchase_source', 'purchase_date',
    'purchase_price', 'purchase_currency', 'sale_price', 'sale_currency',
    'inspection_override', 'has_shaken',
])]
class Car extends Model
{
    /** @use HasFactory<CarFactory> */
    use HasFactory;

    public const LIFECYCLE_ACTIVE = 'active';

    /** At Completed with claims still open, or sold at re-auction (PLAN.md 4.4). */
    public const LIFECYCLE_PARTIAL = 'partially_completed';

    /** Through every stage with every internal claim done. */
    public const LIFECYCLE_FULLY = 'fully_completed';

    public const LIFECYCLE_CANCELLED = 'cancelled';

    /** Internal claims columns (worked on the Completed stage). */
    public const CLAIMS = ['delay', 'rebate', 'shaken'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'purchase_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'stage_entered_at' => 'datetime',
            'inspection_override' => 'boolean',
            'has_shaken' => 'boolean',
            'cancelled_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Make, $this> */
    public function make(): BelongsTo
    {
        return $this->belongsTo(Make::class);
    }

    /** @return BelongsTo<CarModel, $this> */
    public function carModel(): BelongsTo
    {
        return $this->belongsTo(CarModel::class);
    }

    /** @return BelongsTo<Dealer, $this> */
    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    /** @return BelongsTo<Country, $this> */
    public function destinationCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'destination_country_id');
    }

    /** @return BelongsTo<Port, $this> */
    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'destination_port_id');
    }

    /** @return BelongsTo<Port, $this> */
    public function loadPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'load_port_id');
    }

    /** @return BelongsTo<AuctionSite, $this> */
    public function auctionSite(): BelongsTo
    {
        return $this->belongsTo(AuctionSite::class);
    }

    /** @return BelongsTo<ShippingAgent, $this> */
    public function shippingAgent(): BelongsTo
    {
        return $this->belongsTo(ShippingAgent::class);
    }

    /** @return BelongsTo<Yard, $this> */
    public function yard(): BelongsTo
    {
        return $this->belongsTo(Yard::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CarAccessory, $this> */
    public function accessories(): HasMany
    {
        return $this->hasMany(CarAccessory::class);
    }

    /** @return HasOne<CarSaleStage, $this> */
    public function carSale(): HasOne
    {
        return $this->hasOne(CarSaleStage::class);
    }

    /** @return HasOne<ExportCertStage, $this> */
    public function exportCert(): HasOne
    {
        return $this->hasOne(ExportCertStage::class);
    }

    /** @return HasOne<InspectionStage, $this> */
    public function inspection(): HasOne
    {
        return $this->hasOne(InspectionStage::class);
    }

    /** @return HasOne<ForwarderStage, $this> */
    public function forwarder(): HasOne
    {
        return $this->hasOne(ForwarderStage::class);
    }

    /** @return HasOne<FinanceStage, $this> */
    public function finance(): HasOne
    {
        return $this->hasOne(FinanceStage::class);
    }

    /** Payment history, newest first (DECISIONS.md D1). @return HasMany<PaymentEvent, $this> */
    public function paymentEvents(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->latest('occurred_at')->latest('id');
    }

    /** @return HasOne<BlReleaseStage, $this> */
    public function blRelease(): HasOne
    {
        return $this->hasOne(BlReleaseStage::class);
    }

    /**
     * The Accessories stage (sending the extras), not the ticked list.
     *
     * @return HasOne<AccessoriesStage, $this>
     */
    public function accessoriesStage(): HasOne
    {
        return $this->hasOne(AccessoriesStage::class);
    }

    /** @return HasOne<ClosingStage, $this> */
    public function closing(): HasOne
    {
        return $this->hasOne(ClosingStage::class);
    }

    /** @return HasMany<ActivityLog, $this> */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /** @return HasMany<InlandRequest, $this> */
    public function inlandRequests(): HasMany
    {
        return $this->hasMany(InlandRequest::class);
    }

    /**
     * The inland request in play: the latest one not cancelled.
     *
     * @return HasOne<InlandRequest, $this>
     */
    public function inlandRequest(): HasOne
    {
        return $this->hasOne(InlandRequest::class)->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->where('status', '!=', InlandRequest::STATUS_CANCELLED),
        );
    }

    /** @return HasMany<RepairCycle, $this> */
    public function repairCycles(): HasMany
    {
        return $this->hasMany(RepairCycle::class);
    }

    /**
     * The repair cycle in play: the latest one not closed by a failed
     * re-inspection or a re-auction.
     *
     * @return HasOne<RepairCycle, $this>
     */
    public function repairCycle(): HasOne
    {
        return $this->hasOne(RepairCycle::class)->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->whereIn('status', RepairCycle::LIVE),
        );
    }

    /** @return HasMany<ReauctionRecord, $this> */
    public function reauctionRecords(): HasMany
    {
        return $this->hasMany(ReauctionRecord::class);
    }

    /**
     * The re-auction in play (requested or sold), if any.
     *
     * @return HasOne<ReauctionRecord, $this>
     */
    public function reauction(): HasOne
    {
        return $this->hasOne(ReauctionRecord::class)->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->where('status', '!=', ReauctionRecord::STATUS_CANCELLED),
        );
    }

    /** @return HasMany<ReopenRequest, $this> */
    public function reopenRequests(): HasMany
    {
        return $this->hasMany(ReopenRequest::class);
    }

    /** @return HasMany<Comment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * The yard picture shown as the car's photo.
     *
     * @return HasOne<Document, $this>
     */
    public function cover(): HasOne
    {
        return $this->hasOne(Document::class)->where('is_cover', true);
    }

    /** @return HasMany<DocumentDispatch, $this> */
    public function dispatches(): HasMany
    {
        return $this->hasMany(DocumentDispatch::class);
    }

    /** @return HasMany<StageCompletion, $this> */
    public function completions(): HasMany
    {
        return $this->hasMany(StageCompletion::class);
    }

    /** @return HasMany<StageHistory, $this> */
    public function stageHistory(): HasMany
    {
        return $this->hasMany(StageHistory::class);
    }
}
