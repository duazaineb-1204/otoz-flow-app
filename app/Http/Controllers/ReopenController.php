<?php

namespace App\Http\Controllers;

use App\Actions\Cars\Reopen;
use App\Models\Car;
use App\Models\ReopenRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Ask to reopen a stage, and the admin's decision.
 */
class ReopenController extends Controller
{
    public function __construct(private Reopen $reopen) {}

    public function store(Request $request, Car $car): RedirectResponse
    {
        Gate::authorize('view', $car);

        $validated = $request->validate([
            'stage' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $this->reopen->request($car, $validated['stage'], trim($validated['reason']), $request->user());

        return back()->with('toast', ['key' => 'reopen.toast.sent', 'params' => ['folder' => $car->folder_no]]);
    }

    public function decide(Request $request, ReopenRequest $reopenRequest): RedirectResponse
    {
        abort_unless($request->user()->isActiveAdmin(), 403);

        $validated = $request->validate([
            'approve' => ['required', 'boolean'],
            'refusal_reason' => ['required_if:approve,false', 'nullable', 'string', 'max:2000'],
        ]);

        $approve = (bool) $validated['approve'];
        $this->reopen->decide($reopenRequest, $approve, $validated['refusal_reason'] ?? null, $request->user());

        return back()->with('toast', [
            'key' => $approve ? 'reopen.toast.approved' : 'reopen.toast.refused',
            'params' => ['folder' => $reopenRequest->car->folder_no],
        ]);
    }
}
