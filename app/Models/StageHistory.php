<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stretch a car spent in a step: entered, left, and how long in
 * calendar and Japan working days. The open stretch has no exit yet.
 */
#[Table('stage_history')]
#[Fillable(['stage', 'entered_at', 'exited_at', 'calendar_days', 'working_days'])]
class StageHistory extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entered_at' => 'datetime',
            'exited_at' => 'datetime',
            'calendar_days' => 'integer',
            'working_days' => 'integer',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
