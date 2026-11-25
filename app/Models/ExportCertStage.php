<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 2, Export Cert: Japan side, Pakistan side, optional insurance. One row per car; values are plain keys (see StageFields).
 */
#[Table('stage_export_certs')]
#[Fillable(['ad_received_date', 'ad_not_applicable', 'ec_not_applicable', 'issue_ec_date', 'ec_expiry_date', 'share_ec', 'english_ec', 'in_land_transport', 'insurance_status', 'insurer', 'refund_amount', 'refund_currency', 'application_id'])]
class ExportCertStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ad_received_date' => 'date:Y-m-d',
            'issue_ec_date' => 'date:Y-m-d',
            'ec_expiry_date' => 'date:Y-m-d',
            'refund_amount' => 'decimal:2',
            'ad_not_applicable' => 'boolean',
            'ec_not_applicable' => 'boolean',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
