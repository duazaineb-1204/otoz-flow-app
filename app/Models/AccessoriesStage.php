<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 8, Accessories (sending the extras). One row per car; values are plain keys (see StageFields).
 */
#[Table('stage_accessories')]
#[Fillable(['acc_required', 'dispatch_date', 'tracking_no', 'cost', 'cost_currency'])]
class AccessoriesStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acc_required' => 'boolean',
            'dispatch_date' => 'date:Y-m-d',
            'cost' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
