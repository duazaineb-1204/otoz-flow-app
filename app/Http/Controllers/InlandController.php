<?php

namespace App\Http\Controllers;

use App\Actions\Inland\InlandRequests;
use App\Http\Requests\Inland\RecordYardArrivalRequest;
use App\Http\Requests\Inland\SendInlandRequestRequest;
use App\Models\Car;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The Inland request panel in the car drawer.
 */
class InlandController extends Controller
{
    public function __construct(private InlandRequests $inland) {}

    /**
     * Send the request (choosing another company cancels the open one).
     */
    public function send(SendInlandRequestRequest $request, Car $car): RedirectResponse
    {
        $this->inland->send($car, $request->validated(), $request->user());

        return back()->with('toast', ['key' => 'inland.toast.sent', 'params' => ['folder' => $car->folder_no]]);
    }

    /**
     * The inland company replied: approved.
     */
    public function reply(Request $request, Car $car): RedirectResponse
    {
        Gate::authorize('update', $car);

        $this->inland->reply($car, $request->user());

        return back()->with('toast', ['key' => 'inland.toast.replied', 'params' => ['folder' => $car->folder_no]]);
    }

    /**
     * The car arrived at the yard.
     */
    public function arrival(RecordYardArrivalRequest $request, Car $car): RedirectResponse
    {
        $this->inland->arrival(
            $car,
            $request->receivedAt(),
            (int) $request->validated('yard_id'),
            $request->user(),
        );

        return back()->with('toast', ['key' => 'inland.toast.arrived', 'params' => ['folder' => $car->folder_no]]);
    }
}
