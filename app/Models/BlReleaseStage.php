<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 6, BL Release. One row per car; values are plain keys (see StageFields).
 */
#[Table('stage_bl_releases')]
#[Fillable(['bl_dispatch_method', 'bl_courier_tracking_id', 'bl_delivery_status', 'dispatch_date'])]
class BlReleaseStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dispatch_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
