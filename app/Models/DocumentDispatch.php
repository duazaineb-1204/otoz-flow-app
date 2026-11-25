<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sending of papers to the customer (Docs Dispatch).
 */
#[Fillable([
    'documents', 'method', 'tracking_no', 'sent_to', 'dispatched_on', 'expected_by',
    'receipt_status', 'receipt_confirmed_at', 'dispatched_by', 'confirmed_by',
])]
class DocumentDispatch extends Model
{
    public const METHOD_COURIER = 'courier';

    public const METHOD_EMAIL = 'email_whatsapp';

    public const METHODS = [self::METHOD_COURIER, self::METHOD_EMAIL];

    /** Papers that go to the customer (the design's dispatch dialog). */
    public const DOCUMENTS = ['export_certificate', 'english_ec', 'original_bl', 'inspection_certificate'];

    public const RECEIPT_PENDING = 'pending';

    public const RECEIPT_RECEIVED = 'received';

    public const RECEIPT_NOT_RECEIVED = 'not_received';

    /** Days after a courier dispatch before Flow asks whether it arrived. */
    public const RECEIPT_DAYS = 5;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'documents' => 'array',
            'dispatched_on' => 'date:Y-m-d',
            'expected_by' => 'date:Y-m-d',
            'receipt_confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    /** @return BelongsTo<User, $this> */
    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function isCourier(): bool
    {
        return $this->method === self::METHOD_COURIER;
    }

    public function isReceived(): bool
    {
        return $this->receipt_status === self::RECEIPT_RECEIVED;
    }
}
