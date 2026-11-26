<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stage 5, Finance. One row per car; values are plain keys (see StageFields).
 */
#[Table('stage_finances')]
// reversal_open_at is listed so the rules can read it (CarStateBuilder reads
// fillable columns); only PaymentReversals and SetPaymentByHand write it.
#[Fillable(['share_final_invoice', 'payment_status', 'payment_percentage', 'send_docs_approval', 'reversal_open_at'])]
class FinanceStage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'share_final_invoice' => 'boolean',
            'payment_percentage' => 'integer',
            'send_docs_approval' => 'boolean',
            'payment_set_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
