<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Services\Copilot\Copilot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Copilot (PLAN.md 2.2): read-only questions about cars, alarms, payments
 * and tasks, with Helpful / Not helpful feedback.
 */
class CopilotController extends Controller
{
    public function index(Request $request): Response
    {
        $car = $request->integer('car') ? Car::query()->find($request->integer('car'), ['id', 'folder_no']) : null;

        return Inertia::render('copilot/Index', ['car' => $car]);
    }

    public function ask(Request $request, Copilot $copilot): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'car_id' => ['nullable', 'integer', 'exists:cars,id'],
        ]);
        $car = isset($validated['car_id']) ? Car::query()->find($validated['car_id']) : null;

        return response()->json($copilot->ask($validated['question'], $car));
    }

    public function feedback(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:60'],
            'helpful' => ['required', 'boolean'],
        ]);

        DB::table('copilot_feedback')->insert($validated + [
            'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }
}
