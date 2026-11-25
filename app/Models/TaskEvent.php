<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The audit trail of an Intercom task (created, received, completed …).
 */
#[Table('communication_task_events')]
#[Fillable(['user_id', 'event', 'note'])]
class TaskEvent extends Model
{
    public const UPDATED_AT = null;
}
