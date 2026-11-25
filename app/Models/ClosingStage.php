<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 9, Completed: the recycle claim. One row per car; values are plain keys (see StageFields).
 */
#[Table('stage_closings')]
#[Fillable(['recycle_fee', 'recycle_fee_currency', 'recycle_app_date', 'recycle_app_status', 'recycle_payment_received'])]
class ClosingStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recycle_fee' => 'decimal:2',
            'recycle_app_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
