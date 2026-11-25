<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One assignee of an Intercom task: pending, received, then completed.
 */
#[Table('communication_task_assignees')]
#[Fillable(['user_id', 'status', 'received_at', 'completed_at', 'note'])]
class TaskAssignee extends Model
{
    public $timestamps = false;

    public const PENDING = 'pending';

    public const RECEIVED = 'received';

    public const COMPLETED = 'completed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
