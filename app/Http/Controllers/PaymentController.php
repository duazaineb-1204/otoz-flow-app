<?php

namespace App\Http\Controllers;

use App\Actions\Finance\PaymentReversals;
use App\Actions\Finance\SetPaymentByHand;
use App\Http\Requests\Finance\SetPaymentRequest;
use App\Models\Car;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * "Set payment by hand" from the Finance stage.
 */
class PaymentController extends Controller
{
    public function store(SetPaymentRequest $request, Car $car, SetPaymentByHand $set): RedirectResponse
    {
        $set->handle(
            $car,
            $request->validated('status'),
            $request->validated('percentage') === null ? null : (int) $request->validated('percentage'),
            trim($request->validated('reason')),
            $request->user(),
        );

        return back()->with('toast', ['key' => 'payment.toast.saved', 'params' => ['folder' => $car->folder_no]]);
    }

    /**
     * Record a reversal (DECISIONS.md D1): who, when, why and what share is
     * still paid. After Fully Paid it raises "Payment reversed" and holds BL
     * Release.
     */
    public function reverse(Request $request, Car $car, PaymentReversals $reversals): RedirectResponse
    {
        Gate::authorize('update', $car);

        $validated = $request->validate([
            'percentage' => ['required', 'integer', 'min:0', 'max:99'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $reversals->reverse($car, (int) $validated['percentage'], trim($validated['reason']), $request->user());

        return back()->with('toast', ['key' => 'payment.toast.reversed', 'params' => ['folder' => $car->folder_no]]);
    }

    /**
     * The money is in again: Fully Paid, and the BL Release hold is lifted.
     */
    public function resolve(Request $request, Car $car, PaymentReversals $reversals): RedirectResponse
    {
        Gate::authorize('update', $car);

        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        $reversals->resolve($car, trim($validated['reason']), $request->user());

        return back()->with('toast', ['key' => 'payment.toast.resolved', 'params' => ['folder' => $car->folder_no]]);
    }
}
