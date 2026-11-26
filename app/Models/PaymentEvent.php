<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a car's payment history: a payment set, a reversal, or a
 * reversal resolved.
 */
#[Fillable(['kind', 'status_before', 'status_after', 'percentage_after', 'reason', 'user_id', 'occurred_at'])]
class PaymentEvent extends Model
{
    public const PAYMENT = 'payment';

    public const REVERSAL = 'reversal';

    public const RESOLVED = 'resolved';

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'percentage_after' => 'integer'];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
