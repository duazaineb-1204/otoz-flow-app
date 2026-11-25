<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to an inland company to move a car to the yard (Inland stage).
 */
#[Fillable([
    'inland_company_id', 'party_mode', 'sender_name', 'receiver_name', 'channel', 'status',
    'approval_status', 'notes', 'requested_at', 'reply_due_at', 'requested_by',
])]
class InlandRequest extends Model
{
    public const MODE_SAME = 'same_company';

    public const MODE_SEPARATE = 'separate_parties';

    public const MODES = [self::MODE_SAME, self::MODE_SEPARATE];

    public const STATUS_PENDING = 'pending';

    public const STATUS_REPLIED = 'replied';

    public const STATUS_TIMED_OUT = 'timed_out';

    public const STATUS_CANCELLED = 'cancelled';

    public const APPROVED = 'approved';

    /** A reply is due this many hours after the request (reference). */
    public const REPLY_HOURS = 24;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'reply_due_at' => 'datetime',
            'replied_at' => 'datetime',
            'approved_at' => 'datetime',
            'timed_out_at' => 'datetime',
            'receiver_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    /** @return BelongsTo<InlandCompany, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(InlandCompany::class, 'inland_company_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '!=', self::STATUS_CANCELLED);
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVED;
    }

    /**
     * Where the request stands, as the panel and Board pill show it:
     * not_sent, requested (waiting, maybe overdue), approved, received.
     */
    public static function progressOf(?self $request): string
    {
        return match (true) {
            $request === null => 'not_sent',
            $request->receiver_at !== null => 'received',
            $request->isApproved() => 'approved',
            default => 'requested',
        };
    }

    /** Record the company's approval (keeps an earlier reply time). */
    public function markApproved(): void
    {
        $this->status = self::STATUS_REPLIED;
        $this->approval_status = self::APPROVED;
        $this->replied_at ??= now();
        $this->approved_at = now();
        $this->save();
    }

    /** Waiting for a reply (pending, or past due without one). */
    public function awaitsReply(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_TIMED_OUT], true);
    }

    /** No reply and the 24 hours are up. */
    public function isOverdue(): bool
    {
        return $this->awaitsReply() && $this->reply_due_at->isPast();
    }
}
