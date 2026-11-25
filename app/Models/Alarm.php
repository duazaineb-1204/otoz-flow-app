<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something the alarm scheduler watches, with the milestones already
 * alerted (so each fires once).
 */
#[Fillable(['key', 'car_id', 'type', 'status', 'sent', 'triggered_at', 'resolved_at'])]
class Alarm extends Model
{
    public const PENDING = 'pending';

    public const TRIGGERED = 'triggered';

    public const RESOLVED = 'resolved';

    public const CANCELLED = 'cancelled';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sent' => 'array', 'triggered_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
