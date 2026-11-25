<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 3, Insp & Ship. One row per car; values are plain keys (see StageFields).
 */
#[Table('stage_inspections')]
#[Fillable(['apply_inspection', 'inspection_company_id', 'inspection_date', 'inspection_result', 'fail_reason', 'ic_issue_date', 'ic_validity_months', 'ic_expiry_date', 'booking_status'])]
class InspectionStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'apply_inspection' => 'boolean',
            'inspection_date' => 'date:Y-m-d',
            'ic_issue_date' => 'date:Y-m-d',
            'ic_validity_months' => 'integer',
            'ic_expiry_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
