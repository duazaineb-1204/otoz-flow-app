<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 4, Forwarder: consignee, BL copy, shipping invoice, vessel. One row per car; values are plain keys (see StageFields).
 */
#[Table('stage_forwarders')]
#[Fillable(['request_consignee_detail', 'consignee_name', 'consignee_phone', 'consignee_id', 'consignee_address', 'company_name', 'company_email', 'incorporate_cost', 'bl_copy_status', 'bl_copy_issue_date', 'review_consignee_details', 'shipping_invoice_status', 'vessel_name', 'etd', 'eta', 'car_boarded', 'export_document'])]
class ForwarderStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bl_copy_issue_date' => 'date:Y-m-d',
            'etd' => 'date:Y-m-d',
            'eta' => 'date:Y-m-d',
            'car_boarded' => 'boolean',
            'export_document' => 'boolean',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
