<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An Intercom task (communication task). Its number reads MCT-0001.
 */
#[Table('communication_tasks')]
#[Fillable([
    'car_id', 'title', 'type', 'description', 'required_document_type', 'assigned_by',
    'completion_rule', 'due_on', 'status', 'completed_at',
])]
class Task extends Model
{
    public const TYPES = ['call', 'document', 'visit', 'whatsapp', 'email', 'follow_up', 'other'];

    public const RULE_ANY = 'any';

    public const RULE_EVERY = 'every';

    public const OPEN = 'open';

    public const COMPLETED = 'completed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'completed_at' => 'datetime'];
    }

    public function number(): string
    {
        return sprintf('MCT-%04d', $this->id);
    }

    /** @return BelongsTo<Car, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** @return HasMany<TaskAssignee, $this> */
    public function assignees(): HasMany
    {
        return $this->hasMany(TaskAssignee::class);
    }

    /** @return HasMany<TaskEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }
}
