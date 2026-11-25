<?php

namespace App\Http\Controllers;

use App\Actions\Dispatch\DocumentDispatches;
use App\Http\Requests\Dispatch\RecordDispatchRequest;
use App\Models\Car;
use App\Models\DocumentDispatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Docs Dispatch records in the car drawer.
 */
class DispatchController extends Controller
{
    public function __construct(private DocumentDispatches $dispatches) {}

    public function store(RecordDispatchRequest $request, Car $car): RedirectResponse
    {
        $this->dispatches->record($car, $request->validated(), $request->user());

        return back()->with('toast', ['key' => 'dispatch.toast.sent', 'params' => ['folder' => $car->folder_no]]);
    }

    /**
     * Did the customer receive it? { received: bool }
     */
    public function receipt(Request $request, Car $car, DocumentDispatch $dispatch): RedirectResponse
    {
        Gate::authorize('update', $car);
        $validated = $request->validate(['received' => ['required', 'boolean']]);

        $this->dispatches->receipt($dispatch, (bool) $validated['received'], $request->user());

        return back()->with('toast', [
            'key' => $validated['received'] ? 'dispatch.toast.received' : 'dispatch.toast.not_received',
            'params' => ['folder' => $car->folder_no],
        ]);
    }
}
