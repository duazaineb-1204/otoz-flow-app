<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 0, Car Sale: one row per car. Values are plain keys (yes/no,
 * verified/pending …); StageRules reads them.
 */
#[Table('stage_car_sales')]
#[Fillable([
    'vehicle_check', 'import_rule', 'inspection_required', 'accessories_required',
    'customer_approval', 'proforma_invoice', 'auction_payment', 'car_purchased',
])]
class CarSaleStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_approval' => 'boolean',
            'car_purchased' => 'boolean',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
