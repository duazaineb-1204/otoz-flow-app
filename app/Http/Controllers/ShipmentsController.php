<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Support\StageCatalog;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shipments (PLAN.md 2.2): active cars at Forwarder or later, grouped by
 * vessel, with ETD and ETA.
 */
class ShipmentsController extends Controller
{
    public function index(): Response
    {
        $cars = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->where('current_stage', '>=', StageCatalog::get(StageCatalog::FORWARDER)->number)
            ->with(['forwarder:id,car_id,vessel_name,etd,eta,car_boarded', 'make:id,name', 'carModel:id,name',
                'destinationPort:id,name', 'destinationCountry:id,name', 'dealer:id,name'])
            ->get();

        $vessels = $cars->groupBy(fn (Car $car) => $car->forwarder?->vessel_name ?: '')
            ->map(fn ($group, string $vessel) => [
                'vessel' => $vessel === '' ? null : $vessel,
                'etd' => $group->min(fn (Car $car) => $car->forwarder?->etd?->format('Y-m-d')),
                'eta' => $group->max(fn (Car $car) => $car->forwarder?->eta?->format('Y-m-d')),
                'cars' => $group->map(fn (Car $car) => [
                    'id' => $car->id,
                    'folderNo' => $car->folder_no,
                    'title' => trim(($car->make?->name ?? '').' '.($car->carModel?->name ?? '')),
                    'destination' => $car->destinationPort?->name ?? $car->destinationCountry?->name,
                    'dealer' => $car->dealer?->name,
                    'stage' => StageCatalog::forNumber((int) $car->current_stage)->key,
                    'etd' => $car->forwarder?->etd?->format('Y-m-d'),
                    'eta' => $car->forwarder?->eta?->format('Y-m-d'),
                    'boarded' => (bool) $car->forwarder?->car_boarded,
                ])->sortBy('folderNo')->values(),
            ])
            // Vessels by departure; cars without a vessel yet last.
            ->sortBy(fn (array $v) => $v['vessel'] === null ? 'z' : ($v['etd'] ?? 'y'))
            ->values();

        return Inertia::render('shipments/Index', ['vessels' => $vessels, 'total' => $cars->count()]);
    }
}
