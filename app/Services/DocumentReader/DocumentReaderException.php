<?php

namespace App\Services\DocumentReader;

use RuntimeException;

/**
 * Why a document could not be read. The reason is a short code the page
 * turns into a message (scan.errors.*); it never carries document text.
 */
class DocumentReaderException extends RuntimeException
{
    public const NOT_CONFIGURED = 'not_configured';

    public const UNAVAILABLE = 'unavailable';

    public const UNREADABLE = 'unreadable';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Document reader: {$reason}");
    }
}
