<?php

namespace App\Http\Controllers;

use App\Actions\Cars\UpdateStageField;
use App\Http\Requests\Cars\UpdateStageFieldRequest;
use App\Models\Car;
use Illuminate\Http\RedirectResponse;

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
}
