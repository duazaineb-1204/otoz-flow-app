<?php

namespace App\Services\DocumentReader;

use Illuminate\Http\UploadedFile;

/**
 * Scan & Fill (PLAN.md 5.2): reads an uploaded document and suggests
 * values for the fields it holds. It never saves anything; the person
 * checks the values and applies them.
 */
interface DocumentReader
{
    /** Driver name shown on the page (claude, fake). */
    public function name(): string;

    /**
     * @param  array<string, string>  $fields  field key => field type (date, text)
     * @return array<string, array{value: string, confidence: float}>
     *
     * @throws DocumentReaderException when the document cannot be read
     */
    public function read(UploadedFile $file, string $type, array $fields): array;
}
