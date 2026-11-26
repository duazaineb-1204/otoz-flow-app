<?php

namespace App\Services\DocumentReader;

use Illuminate\Http\UploadedFile;

/**
 * Fixed sample values, for tests and for trying Scan & Fill without an
 * API key. Never calls any service.
 */
class FakeReader implements DocumentReader
{
    /** One value per field Scan & Fill knows; the ETA is marked unsure. */
    public const SAMPLES = [
        'export_cert.issue_ec_date' => ['value' => '2026-11-02', 'confidence' => 0.97],
        'export_cert.ec_expiry_date' => ['value' => '2027-05-01', 'confidence' => 0.95],
        'insp_ship.inspection_date' => ['value' => '2026-11-04', 'confidence' => 0.93],
        'insp_ship.ic_issue_date' => ['value' => '2026-11-05', 'confidence' => 0.91],
        'car.lot_no' => ['value' => '40211', 'confidence' => 0.98],
        'car.pos_no' => ['value' => 'P-118', 'confidence' => 0.62],
        'forwarder.vessel_name' => ['value' => 'Morning Celine', 'confidence' => 0.96],
        'forwarder.etd' => ['value' => '2026-11-28', 'confidence' => 0.9],
        'forwarder.eta' => ['value' => '2026-12-24', 'confidence' => 0.55],
    ];

    public function name(): string
    {
        return 'fake';
    }

    public function read(UploadedFile $file, string $type, array $fields): array
    {
        return array_intersect_key(self::SAMPLES, $fields);
    }
}
