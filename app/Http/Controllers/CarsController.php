<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\ReauctionRecord;
use App\Support\StageCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cars (PLAN.md 2.2): every car, any lifecycle. Search by folder,
 * chassis, country or everything; lifecycle chips (All, Active,
 * Partially / Fully Completed, Cancelled, Re-auction, Archive); sort.
 */
class CarsController extends Controller
{
    public const CHIPS = ['all', 'active', 'partially_completed', 'fully_completed', 'cancelled', 'reauction', 'archive'];

    public const MODES = ['all', 'folder', 'chassis', 'country'];

    public const SORTS = ['newest', 'oldest', 'folder', 'stage'];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $mode = in_array($request->query('mode'), self::MODES, true) ? $request->query('mode') : 'all';
        $chip = in_array($request->query('chip'), self::CHIPS, true) ? $request->query('chip') : 'all';
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'newest';

        $searched = Car::query()->when($q !== '', fn (Builder $query) => self::search($query, $q, $mode));

        // Lifecycle chips in one grouped query (DECISIONS.md D4); re-auction
        // and archive need their own conditions.
        $byLifecycle = (clone $searched)->toBase()->selectRaw('lifecycle_status, count(*) as n')
            ->groupBy('lifecycle_status')->pluck('n', 'lifecycle_status');

        $counts = ['all' => (int) $byLifecycle->sum()];
        foreach (self::CHIPS as $key) {
            $counts[$key] = match ($key) {
                'all' => $counts['all'],
                'reauction', 'archive' => self::chip(clone $searched, $key)->count(),
                default => (int) ($byLifecycle[$key] ?? 0),
            };
        }

        $cars = self::chip($searched, $chip)
            ->with(['make:id,name', 'carModel:id,name', 'destinationCountry:id,name', 'destinationPort:id,name', 'owner:id,name', 'dealer:id,name', 'finance:id,car_id,payment_status,payment_percentage,reversal_open_at'])
            ->when($sort === 'newest', fn ($query) => $query->latest('id'))
            ->when($sort === 'oldest', fn ($query) => $query->oldest('id'))
            ->when($sort === 'folder', fn ($query) => $query->orderBy('folder_no'))
            ->when($sort === 'stage', fn ($query) => $query->orderByDesc('current_stage')->latest('id'))
            ->paginate(50)->withQueryString()
            ->through(fn (Car $car) => [
                'id' => $car->id,
                'folderNo' => $car->folder_no,
                'title' => trim(($car->registration_year ?? '').' '.($car->make?->name ?? '').' '.($car->carModel?->name ?? '')),
                'chassisNo' => $car->chassis_no,
                'destination' => $car->destinationPort?->name ?? $car->destinationCountry?->name,
                'country' => $car->destinationCountry?->name,
                'lifecycle' => $car->lifecycle_status,
                'stage' => StageCatalog::forNumber((int) $car->current_stage)->key,
                'owner' => $car->owner?->name,
                'dealer' => $car->dealer?->name,
                'payment' => $car->finance?->payment_status,
                'paid' => $car->finance?->payment_percentage,
                'reversed' => $car->finance?->reversal_open_at !== null,
                'days' => $car->lifecycle_status === Car::LIFECYCLE_ACTIVE && $car->stage_entered_at
                    ? (int) $car->stage_entered_at->diffInDays(now()) : null,
                'purchaseDate' => $car->purchase_date?->format('Y-m-d'),
            ]);

        return Inertia::render('cars/Index', [
            'cars' => $cars,
            'counts' => $counts,
            'filters' => ['q' => $q, 'mode' => $mode, 'chip' => $chip, 'sort' => $sort],
        ]);
    }

    /**
     * @param  Builder<Car>  $query
     * @return Builder<Car>
     */
    private static function search(Builder $query, string $q, string $mode): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $country = fn (Builder $w) => $w->whereHas('destinationCountry', fn ($c) => $c->where('name', 'like', $like));

        return match ($mode) {
            'folder' => $query->where('folder_no', 'like', $like),
            'chassis' => $query->where('chassis_no', 'like', $like),
            'country' => $country($query),
            default => $query->where(fn (Builder $w) => $w
                ->where('folder_no', 'like', $like)
                ->orWhere('chassis_no', 'like', $like)
                ->orWhere('reference_no', 'like', $like)
                ->orWhere('lot_no', 'like', $like)
                ->orWhereHas('destinationCountry', fn ($c) => $c->where('name', 'like', $like))
                ->orWhereHas('dealer', fn ($d) => $d->where('name', 'like', $like))
                ->orWhereHas('make', fn ($m) => $m->where('name', 'like', $like))),
        };
    }

    /**
     * @param  Builder<Car>  $query
     * @return Builder<Car>
     */
    private static function chip(Builder $query, string $chip): Builder
    {
        return match ($chip) {
            'all' => $query,
            'reauction' => $query->whereHas('reauctionRecords', fn ($r) => $r->where('status', '!=', ReauctionRecord::STATUS_CANCELLED)),
            // Archived cars of the last N months (config flow.archive_retention_months).
            'archive' => $query->whereNotNull('archived_at')
                ->where('archived_at', '>=', now()->subMonths((int) config('flow.archive_retention_months'))),
            default => $query->where('lifecycle_status', $chip),
        };
    }
}
