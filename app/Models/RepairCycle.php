<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One repair attempt after a failed inspection (Insp & Ship). A failed
 * re-inspection closes it; the next decision opens a new one.
 */
#[Table('inspection_repair_cycles')]
#[Fillable([
    'cycle_number', 'status', 'failure_reason', 'quoted_cost', 'quoted_cost_currency',
    'actual_cost', 'actual_cost_currency', 'repair_date', 'notes', 'customer_approval',
    're_inspection_requested', 're_inspection_cost', 're_inspection_cost_currency',
    're_inspection_date', 're_inspection_result', 'repair_completed_at', 'closed_at', 'created_by',
])]
class RepairCycle extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_REPAIRED = 'repair_completed';

    public const STATUS_PASSED = 're_inspection_passed';

    public const STATUS_FAILED = 're_inspection_failed';

    public const STATUS_ABANDONED = 'abandoned_for_reauction';

    /** Cycles still in play (not closed by a failed re-inspection or re-auction). */
    public const LIVE = [self::STATUS_OPEN, self::STATUS_REPAIRED, self::STATUS_PASSED];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quoted_cost' => 'decimal:2',
            'actual_cost' => 'decimal:2',
            're_inspection_cost' => 'decimal:2',
            'repair_date' => 'date:Y-m-d',
            're_inspection_date' => 'date:Y-m-d',
            're_inspection_requested' => 'boolean',
            'repair_completed_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /** Repaired, the customer agreed, and the re-inspection result is not in yet. */
    public function awaitsReinspection(): bool
    {
        return $this->status === self::STATUS_REPAIRED && $this->customer_approval === 'yes';
    }
}
