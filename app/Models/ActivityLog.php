<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing that happened to a car: a field changed, a stage completed, a
 * document uploaded … (PLAN.md 3.5). Written once, never edited.
 */
#[Fillable(['user_id', 'type', 'stage', 'field', 'old_value', 'new_value', 'message'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_CREATED = 'created';

    public const TYPE_FIELD = 'field';

    /** A stage completed; `new_value` is the stage the car moved to. */
    public const TYPE_STAGE = 'stage';

    /** Inland request events; `field` says which (inland.request, inland.reply …). */
    public const TYPE_INLAND = 'inland';

    /** Inspection failure events (decision, repaired, re-inspection, sold). */
    public const TYPE_INSPECTION = 'inspection';

    /** Payment set by hand; `message` holds the reason. */
    public const TYPE_PAYMENT = 'payment';

    /** Docs Dispatch: sent (value: method) or receipt (value: status); `message` lists the documents. */
    public const TYPE_DISPATCH = 'dispatch';

    /** Cancelled (value: reason, message: note), released, or the lifecycle status changing. */
    public const TYPE_LIFECYCLE = 'lifecycle';

    /** An internal claim's status (field: claim.delay / rebate / shaken). */
    public const TYPE_CLAIM = 'claim';

    /** Uploaded / replaced / deleted (value: type, message: file names). */
    public const TYPE_DOCUMENT = 'document';

    /** A chat comment or reply (message: the start of it). */
    public const TYPE_COMMENT = 'comment';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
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
