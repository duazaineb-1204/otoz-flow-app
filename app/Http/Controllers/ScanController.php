<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Services\DocumentReader\DocumentReader;
use App\Services\DocumentReader\DocumentReaderException;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageFields;
use App\Services\Flow\StageRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Scan & Fill (PLAN.md 2.2 and 5.2): pick a car and a document type,
 * upload, read (DocumentReader), review each value against what is saved, and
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

    public function index(Request $request, DocumentReader $driver): Response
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
    /**
     * Read the uploaded document and suggest values. Nothing is saved here:
     * the page shows the values to check, and Apply saves them. A failure
     * comes back as a reason code, so the page can say why and keep manual
     * entry working.
     */
    public function read(Request $request, DocumentReader $driver): JsonResponse
    {
        $validated = $request->validate([
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'type' => ['required', 'in:'.implode(',', array_keys(self::FIELDS))],
            'file' => ['required', 'file', 'max:'.config('flow.upload_max_kilobytes'), 'mimes:'.implode(',', config('flow.upload_mimes'))],
        ]);

        // The same rule as uploading a document to the car.
        Gate::authorize('update', Car::query()->findOrFail($validated['car_id']));

        try {
            $values = $driver->read($validated['file'], $validated['type'], self::fieldTypes($validated['type']));
        } catch (DocumentReaderException $e) {
            return response()->json(['values' => [], 'error' => $e->reason], 422);
        }

        return response()->json(['values' => $values, 'error' => null]);
    }

    /**
     * The document type's fields and their input type (date or text).
     *
     * @return array<string, string>
     */
    public static function fieldTypes(string $type): array
    {
        $types = [];

        foreach (self::FIELDS[$type] ?? [] as $stage => $keys) {
            foreach (StageFields::forStage($stage) as $field) {
                if (in_array($field['key'], $keys, true)) {
                    $types[$field['key']] = $field['type'] === 'date' ? 'date' : 'text';
                }
            }
        }

        return $types;
    }
}
