<?php

namespace App\Services\Ocr;

use Illuminate\Http\UploadedFile;

/**
 * Reads a document for Scan & Fill (PLAN.md 5.2). A real OCR service can
 * be plugged in later; until then the manual driver reads nothing and the
 * person types or confirms the values.
 */
interface OcrDriver
{
    /** Shown on the page (e.g. "manual"). */
    public function name(): string;

    /**
     * Values found in the file, by stage field key, with how sure the
     * reader is (0–1). An empty list means "type them yourself".
     *
     * @return array<string, array{value: string, confidence: float}>
     */
    public function read(UploadedFile $file, string $type): array;
}
