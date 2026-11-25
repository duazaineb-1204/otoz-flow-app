<?php

namespace App\Http\Controllers;

use App\Actions\Cars\CompleteStage;
use App\Actions\Cars\UpdateStageField;
use App\Http\Requests\Cars\UpdateStageFieldRequest;
use App\Models\Car;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StageFieldController extends Controller
{
    /**
     * Save one field of one stage; the drawer reloads with the new state.
     */
    public function update(UpdateStageFieldRequest $request, Car $car, string $stage, UpdateStageField $update): RedirectResponse
    {
        $update->handle($car, $stage, $request->definition(), $request->value(), $request->user());

        return back();
    }

    /**
     * Mark a stage completed; the car moves to the next stage that applies.
     */
    public function complete(Request $request, Car $car, string $stage, CompleteStage $complete): RedirectResponse
    {
        Gate::authorize('update', $car);

        $next = $complete->handle($car, $stage, $request->user());

        return back()->with('toast', $next === null
            ? ['key' => 'complete.finished', 'params' => ['folder' => $car->folder_no]]
            : ['key' => 'complete.moved', 'params' => ['folder' => $car->folder_no, 'stage' => $next]]);
    }
}
