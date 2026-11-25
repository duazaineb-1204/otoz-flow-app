<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageFields;
use App\Services\Flow\StageRules;
use App\Services\Ocr\OcrDriver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Scan & Fill (PLAN.md 2.2 and 5.2): pick a car and a document type,
 * upload, read (OcrDriver), review each value against what is saved, and
 * apply. Applying goes through the usual document and field endpoints, so
 * every rule and lock still holds.
 */
class ScanController extends Controller
{
    /** The fields each document type can fill (stage => keys). */
    public const FIELDS = [
        'export_certificate' => ['export_cert' => ['export_cert.issue_ec_date', 'export_cert.ec_expiry_date']],
        'inspection_certificate' => ['insp_ship' => ['insp_ship.inspection_date', 'insp_ship.ic_issue_date']],
        'auction_sheet' => ['data_entry' => ['car.lot_no', 'car.pos_no']],
        'copy_bl' => ['forwarder' => ['forwarder.vessel_name', 'forwarder.etd', 'forwarder.eta']],
    ];

    public function index(Request $request, OcrDriver $driver): Response
    {
        $car = $request->integer('car') ? Car::query()->with(CarStateBuilder::RELATIONS)->find($request->integer('car')) : null;
        $saved = [];

        if ($car !== null) {
            $state = CarStateBuilder::for($car);
            $fields = StageFields::forCar($car, StageRules::for($state), $state);

            foreach (self::FIELDS as $stages) {
                foreach ($stages as $stage => $keys) {
                    foreach ($fields[$stage] ?? [] as $field) {
                        if (in_array($field['key'], $keys, true)) {
                            $saved[$field['key']] = ['value' => $field['value'], 'lock' => $field['lock'], 'type' => $field['type']];
                        }
                    }
                }
            }
        }

        return Inertia::render('scan/Index', [
            'driver' => $driver->name(),
            'fields' => self::FIELDS,
            'car' => $car === null ? null : ['id' => $car->id, 'folderNo' => $car->folder_no, 'lifecycle' => $car->lifecycle_status],
            'saved' => $saved,
        ]);
    }

    /**
     * Read one file (JSON).
     */
    public function read(Request $request, OcrDriver $driver): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:'.implode(',', array_keys(self::FIELDS))],
            'file' => ['required', 'file', 'max:'.config('flow.upload_max_kilobytes'), 'mimes:'.implode(',', config('flow.upload_mimes'))],
        ]);

        return response()->json(['values' => $driver->read($validated['file'], $validated['type'])]);
    }
}
