<?php

namespace App\Http\Controllers;

use App\Actions\Finance\SetPaymentByHand;
use App\Http\Requests\Finance\SetPaymentRequest;
use App\Models\Car;
use Illuminate\Http\RedirectResponse;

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
}
