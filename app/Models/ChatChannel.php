<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A team channel (# general …) or a direct conversation between two people.
 */
#[Fillable(['key', 'kind'])]
class ChatChannel extends Model
{
    public const CHANNEL = 'channel';

    public const DIRECT = 'direct';

    /** @return HasMany<ChatMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'channel_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_channel_members', 'channel_id');
    }

    /** Channels are open to everyone; a direct conversation to its two people. */
    public function canSee(User $user): bool
    {
        return $this->kind === self::CHANNEL || $this->members()->whereKey($user->id)->exists();
    }
}
