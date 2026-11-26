<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Support\StageCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The command palette's car search (design top bar "Search folder,
 * chassis, model or action"): up to 8 cars, any lifecycle.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        // An empty or one-letter query lists the first active cars (design:
        // the palette opens on its Cars section).
        if (mb_strlen($q) < 2) {
            return response()->json(['cars' => Car::query()
                ->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)->orderBy('folder_no')->limit(6)
                ->with(['make:id,name', 'carModel:id,name'])->get()
                ->map(fn (Car $car) => self::row($car))]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        $cars = Car::query()
            ->where(fn (Builder $w) => $w->where('folder_no', 'like', $like)
                ->orWhere('chassis_no', 'like', $like)
                ->orWhere('reference_no', 'like', $like)
                ->orWhereHas('make', fn ($m) => $m->where('name', 'like', $like))
                ->orWhereHas('carModel', fn ($m) => $m->where('name', 'like', $like)))
            ->with(['make:id,name', 'carModel:id,name'])
            ->orderByRaw('folder_no like ? desc', [$q.'%'])->latest('id')->limit(8)->get()
            ->map(fn (Car $car) => self::row($car));

        return response()->json(['cars' => $cars]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(Car $car): array
    {
        return [
            'id' => $car->id,
            'folderNo' => $car->folder_no,
            'title' => trim(($car->make?->name ?? '').' '.($car->carModel?->name ?? '')),
            'chassisNo' => $car->chassis_no,
            'lifecycle' => $car->lifecycle_status,
            'stage' => StageCatalog::forNumber((int) $car->current_stage)->key,
        ];
    }
}
