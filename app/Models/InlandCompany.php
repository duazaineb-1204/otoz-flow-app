<?php

namespace App\Models;

use App\Models\Concerns\IsLookup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'email', 'phone', 'channel', 'is_active'])]
class InlandCompany extends Model
{
    use HasFactory, IsLookup;

    public const CHANNELS = ['email', 'whatsapp', 'both'];
}
