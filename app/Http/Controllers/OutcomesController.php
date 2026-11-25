<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\ReauctionRecord;
use App\Support\InternalClaims;
use App\Support\StageCatalog;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Outcomes (PLAN.md 2.2 and 4.4): Cancelled (release), Re-auction (P/L),
 * Open claims (still to recover), Tax docs (200+ days without the
 * Auction Document or Export Certificate), Fully Completed, Archive.
 */
class OutcomesController extends Controller
{
    private const LIMIT = 200;

    public function index(): Response
    {
        $with = ['make:id,name', 'carModel:id,name', 'dealer:id,name'];
        $base = fn (Car $car) => [
            'id' => $car->id,
            'folderNo' => $car->folder_no,
            'title' => trim(($car->make?->name ?? '').' '.($car->carModel?->name ?? '')),
            'dealer' => $car->dealer?->name,
        ];

        $cancelled = Car::query()->where('lifecycle_status', Car::LIFECYCLE_CANCELLED)->with($with)
            ->latest('cancelled_at')->limit(self::LIMIT)->get()
            ->map(fn (Car $car) => [...$base($car),
                'reason' => $car->cancel_reason,
                'note' => $car->cancel_note,
                'at' => $car->cancelled_at?->format('Y-m-d'),
                'stage' => $car->cancelled_at_stage === null ? null : StageCatalog::forNumber((int) $car->cancelled_at_stage)->key,
                'releasable' => StageCatalog::isCancellable((int) ($car->cancelled_at_stage ?? $car->current_stage)),
            ]);

        $reauction = ReauctionRecord::query()->where('status', '!=', ReauctionRecord::STATUS_CANCELLED)
            ->with(['car' => fn ($q) => $q->with($with), 'auctionSite:id,name', 'dealer:id,name'])
            ->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (ReauctionRecord $r) => [...$base($r->car),
                'status' => $r->status,
                'reason' => $r->reason,
                'method' => $r->sale_method,
                'where' => $r->auctionSite?->name ?? $r->buyer_name ?? $r->dealer?->name,
                'purchase' => $r->purchase_price === null ? null : ['amount' => $r->purchase_price, 'currency' => $r->purchase_currency],
                'sale' => $r->sale_price === null ? null : ['amount' => $r->sale_price, 'currency' => $r->sale_currency],
                'profitLoss' => $r->profit_loss === null ? null : ['amount' => $r->profit_loss, 'currency' => $r->profit_loss_currency],
            ]);

        $openClaims = Car::query()->where('lifecycle_status', Car::LIFECYCLE_PARTIAL)->with([...$with, 'closing'])
            ->latest('archived_at')->limit(self::LIMIT)->get()
            ->map(fn (Car $car) => [...$base($car), 'pending' => InternalClaims::for($car)->pending()]);

        $taxDocs = Car::query()->where('lifecycle_status', '!=', Car::LIFECYCLE_CANCELLED)
            ->where('purchase_date', '<=', now()->subDays(200)->toDateString())
            ->where(fn (Builder $q) => $q
                ->whereDoesntHave('documents', fn ($d) => $d->where('type', 'auction_document'))
                ->orWhereDoesntHave('documents', fn ($d) => $d->where('type', 'export_certificate')))
            ->with([...$with, 'documents:id,car_id,type'])->oldest('purchase_date')->limit(self::LIMIT)->get()
            ->map(fn (Car $car) => [...$base($car),
                'purchased' => $car->purchase_date?->format('Y-m-d'),
                'days' => (int) $car->purchase_date?->diffInDays(now()),
                'missing' => array_values(array_filter(['auction_document', 'export_certificate'],
                    fn (string $type) => ! $car->documents->contains('type', $type))),
                'lifecycle' => $car->lifecycle_status,
                'stage' => StageCatalog::forNumber((int) $car->current_stage)->key,
            ]);

        $closed = fn (Builder $query) => $query->with($with)->latest('archived_at')->limit(self::LIMIT)->get()
            ->map(fn (Car $car) => [...$base($car), 'lifecycle' => $car->lifecycle_status, 'at' => $car->archived_at?->format('Y-m-d')]);

        return Inertia::render('outcomes/Index', [
            'cancelled' => $cancelled,
            'reauction' => $reauction,
            'openClaims' => $openClaims,
            'taxDocs' => $taxDocs,
            'fully' => $closed(Car::query()->where('lifecycle_status', Car::LIFECYCLE_FULLY)),
            'archive' => $closed(Car::query()->whereNotNull('archived_at')
                ->where('archived_at', '>=', now()->subMonths((int) config('flow.archive_retention_months')))),
            'retentionMonths' => (int) config('flow.archive_retention_months'),
        ]);
    }
}
