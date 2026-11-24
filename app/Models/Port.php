<?php

namespace App\Models;

use App\Models\Concerns\IsLookup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'kind', 'country_id', 'is_active'])]
class Port extends Model
{
    use HasFactory, IsLookup;

    public const KIND_LOAD = 'load';

    public const KIND_DESTINATION = 'destination';

    public const KINDS = [self::KIND_LOAD, self::KIND_DESTINATION];

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
