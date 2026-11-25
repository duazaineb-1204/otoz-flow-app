<?php

namespace App\Services\Ocr;

use Illuminate\Http\UploadedFile;

/**
 * No OCR connected: nothing is read; the review step is typed by hand.
 */
class ManualDriver implements OcrDriver
{
    public function name(): string
    {
        return 'manual';
    }

    public function read(UploadedFile $file, string $type): array
    {
        return [];
    }
}
