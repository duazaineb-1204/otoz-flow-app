<?php

namespace App\Models;

use App\Support\WorkingDays;
use DateTimeInterface;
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

    /**
     * Close the open stretch for this step (or record one from when the
     * car entered it, for cars older than stage history).
     */
    public static function close(Car $car, string $stage, DateTimeInterface $at): void
    {
        $stretch = $car->stageHistory()->whereNull('exited_at')->where('stage', $stage)->latest('entered_at')->first()
            ?? new self(['stage' => $stage, 'entered_at' => $car->stage_entered_at ?? $car->created_at]);

        $stretch->car()->associate($car);
        $stretch->exited_at = $at;
        $stretch->calendar_days = (int) $stretch->entered_at->startOfDay()->diffInDays($at, true);
        $stretch->working_days = WorkingDays::between($stretch->entered_at, $at);
        $stretch->save();
    }
}
