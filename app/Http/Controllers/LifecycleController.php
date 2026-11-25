<?php

namespace App\Http\Controllers;

use App\Actions\Cars\Lifecycle;
use App\Actions\Cars\UpdateClaim;
use App\Models\Car;
use App\Support\InternalClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Cancel a car, release a cancellation, and the internal claims.
 */
class LifecycleController extends Controller
{
    public function __construct(private Lifecycle $lifecycle) {}

    public function cancel(Request $request, Car $car): RedirectResponse
    {
        Gate::authorize('update', $car);

        $validated = $request->validate([
            'reason' => ['required', Rule::in(array_keys(config('flow.cancel_reasons')))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->lifecycle->cancel($car, $validated['reason'], $validated['note'] ?? null, $request->user());

        return back()->with('toast', ['key' => 'closing.toast.cancelled', 'params' => ['folder' => $car->folder_no]]);
    }

    public function release(Request $request, Car $car): RedirectResponse
    {
        Gate::authorize('release', $car);

        $this->lifecycle->release($car, $request->user());

        return back()->with('toast', ['key' => 'closing.toast.released', 'params' => ['folder' => $car->folder_no]]);
    }

    /**
     * One internal claim: { claim: delay|rebate|shaken, status }.
     */
    public function claim(Request $request, Car $car, UpdateClaim $update): RedirectResponse
    {
        Gate::authorize('workClaims', $car);

        $validated = $request->validate([
            'claim' => ['required', Rule::in(Car::CLAIMS)],
            'status' => ['nullable', Rule::in(InternalClaims::STATUSES[$request->input('claim')] ?? [])],
        ]);

        $update->handle($car, $validated['claim'], $validated['status'] ?? null, $request->user());

        return back();
    }
}
