<?php

namespace App\Http\Controllers;

use App\Actions\Finance\SetPaymentByHand;
use App\Models\Car;
use App\Models\FinanceStage;
use App\Services\Flow\Query\BoardQuery;
use App\Support\StageCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Finance chase (PLAN.md 2.2): the cars at Finance with how much is paid,
 * how long they have waited and whether the final invoice went out, and a
 * banner for payments set by hand. Reversed payments need a ledger
 * (deferred), so there are none yet.
 */
class FinanceChaseController extends Controller
{
    public function index(Request $request): Response
    {
        $cards = BoardQuery::cards($request->user())->where('stage', StageCatalog::FINANCE)->keyBy('id');
        $finance = FinanceStage::query()->whereIn('car_id', $cards->keys())->get()->keyBy('car_id');

        $rows = $cards->map(fn (array $car) => [
            'id' => $car['id'],
            'folderNo' => $car['folderNo'],
            'title' => trim(($car['year'] ?? '').' '.($car['make'] ?? '').' '.($car['model'] ?? '')),
            'dealer' => $car['dealer'],
            'days' => $car['days'],
            'late' => $car['late'],
            'status' => $finance->get($car['id'])?->payment_status,
            'percentage' => $finance->get($car['id'])?->payment_percentage,
            'byHand' => $finance->get($car['id'])?->payment_source === SetPaymentByHand::SOURCE_MANUAL,
            'finalInvoice' => (bool) $finance->get($car['id'])?->share_final_invoice,
        ])->sortByDesc('days')->values();

        $byHand = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->whereHas('finance', fn ($q) => $q->where('payment_source', SetPaymentByHand::SOURCE_MANUAL)->where('payment_status', 'fully_paid'))
            ->count();

        return Inertia::render('finance/Index', ['cars' => $rows, 'fullyPaidByHand' => $byHand]);
    }
}
