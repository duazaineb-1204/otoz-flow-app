<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\FinanceStage;
use App\Services\Flow\Query\BoardQuery;
use App\Support\StageCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Analytics (PLAN.md 2.2): the active cars with what the figures need;
 * the page filters (dealer, destination, stage, make) and works out the
 * tiles, the per-stage chart, the aging list, fully-paid sales and the
 * money still to collect (lib/analytics.ts).
 */
class AnalyticsController extends Controller
{
    public function index(Request $request): Response
    {
        $cards = BoardQuery::cards($request->user())->keyBy('id');
        $cars = Car::query()->whereIn('id', $cards->keys())->get(['id', 'purchase_date', 'sale_price', 'sale_currency'])->keyBy('id');
        $finance = FinanceStage::query()->whereIn('car_id', $cards->keys())->get(['car_id', 'payment_status', 'payment_percentage'])->keyBy('car_id');

        return Inertia::render('analytics/Index', [
            'cars' => $cards->map(fn (array $card) => [
                'id' => $card['id'],
                'folderNo' => $card['folderNo'],
                'make' => $card['make'],
                'model' => $card['model'],
                'dealer' => $card['dealer'],
                'country' => $card['country'],
                'stage' => $card['stage'],
                'days' => $card['days'],
                'target' => $card['target'],
                'late' => $card['late'],
                'purchased' => $cars->get($card['id'])?->purchase_date?->format('Y-m-d'),
                'sale' => $cars->get($card['id'])?->sale_price === null ? null
                    : ['amount' => (float) $cars[$card['id']]->sale_price, 'currency' => $cars[$card['id']]->sale_currency],
                'paidPercent' => (int) ($finance->get($card['id'])?->payment_percentage ?? 0),
                'fullyPaid' => $finance->get($card['id'])?->payment_status === 'fully_paid',
            ])->values(),
            'stageTargets' => collect(StageCatalog::all())->map(fn ($stage) => ['key' => $stage->key, 'target' => $stage->targetWorkingDays])->values(),
        ]);
    }
}
