<?php

namespace App\Http\Controllers;

use App\Actions\Inspection\InspectionFailure;
use App\Http\Requests\Inspection\DecideRequest;
use App\Http\Requests\Inspection\ReauctionSaleRequest;
use App\Http\Requests\Inspection\ReinspectionRequest;
use App\Http\Requests\Inspection\RepairRequest;
use App\Models\Car;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The "Inspection failed · next action" panel in the car drawer.
 */
class InspectionController extends Controller
{
    public function __construct(private InspectionFailure $failure) {}

    public function decide(DecideRequest $request, Car $car): RedirectResponse
    {
        $decision = $request->validated('decision');
        $this->failure->decide($car, $decision, $request->user());

        return back()->with('toast', ['key' => "inspection.toast.{$decision}", 'params' => ['folder' => $car->folder_no]]);
    }

    public function repair(RepairRequest $request, Car $car): RedirectResponse
    {
        $this->failure->repair($car, $request->validated(), $request->user());

        return back();
    }

    public function repairDone(Request $request, Car $car): RedirectResponse
    {
        Gate::authorize('update', $car);

        $this->failure->repairDone($car, $request->user());

        return back()->with('toast', ['key' => 'inspection.toast.repaired', 'params' => ['folder' => $car->folder_no]]);
    }

    public function reinspection(ReinspectionRequest $request, Car $car): RedirectResponse
    {
        $result = $request->validated('result');
        $this->failure->reinspection($car, $result, $request->reinspectedOn(), $request->validated('re_inspection_cost'), $request->user());

        return back()->with('toast', ['key' => "inspection.toast.reinspection_{$result}", 'params' => ['folder' => $car->folder_no]]);
    }

    public function sell(ReauctionSaleRequest $request, Car $car): RedirectResponse
    {
        $this->failure->sell($car, $request->validated(), $request->user());

        return back()->with('toast', ['key' => 'inspection.toast.sold', 'params' => ['folder' => $car->folder_no]]);
    }
}
