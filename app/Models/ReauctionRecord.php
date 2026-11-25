<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A car sent to re-auction after a failed inspection, and its sale. Only
 * one active record per car.
 */
#[Fillable([
    'reason', 'status', 'sale_method', 'buyer_name', 'dealer_id', 'auction_site_id', 'lot_no',
    'purchase_price', 'purchase_currency', 'sale_price', 'sale_currency',
    'profit_loss', 'profit_loss_currency', 'sale_date', 'requested_by', 'recorded_by',
])]
class ReauctionRecord extends Model
{
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const METHOD_LOCAL = 'local_sale';

    public const METHOD_AUCTION = 'auction_site_sale';

    public const METHODS = [self::METHOD_LOCAL, self::METHOD_AUCTION];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'profit_loss' => 'decimal:2',
            'sale_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    /** @return BelongsTo<Dealer, $this> */
    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    /** @return BelongsTo<AuctionSite, $this> */
    public function auctionSite(): BelongsTo
    {
        return $this->belongsTo(AuctionSite::class);
    }

    public function isSold(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}
