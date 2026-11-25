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
     * A country's destination port when it has exactly one (Pakistan:
     * Karachi), so it can be filled in; otherwise Data Entry asks.
     */
    public static function onlyDestinationOf(?Country $country): ?int
    {
        if ($country === null) {
            return null;
        }

        $ports = self::query()->active()
            ->where('kind', self::KIND_DESTINATION)
            ->where('country_id', $country->id)
            ->pluck('id');

        return $ports->count() === 1 ? $ports->first() : null;
    }

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
