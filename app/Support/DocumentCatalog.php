<?php

namespace App\Support;

/**
 * The document types (config flow.document_types, PLAN.md 4.6): which are
 * important, which take several files (yard pictures), which keep every
 * version (Copy BL, which also can't be deleted).
 */
final class DocumentCatalog
{
    /** @return list<string> */
    public static function types(): array
    {
        return array_keys(config('flow.document_types'));
    }

    /** @return list<string> */
    public static function important(): array
    {
        return array_keys(array_filter(config('flow.document_types'), fn (array $type) => $type['important']));
    }

    public static function exists(string $type): bool
    {
        return array_key_exists($type, config('flow.document_types'));
    }

    /** Several files at once (yard pictures). */
    public static function multiple(string $type): bool
    {
        return (bool) (config("flow.document_types.{$type}.multiple") ?? false);
    }

    /** Every upload kept as a new version (Copy BL). */
    public static function versioned(string $type): bool
    {
        return (bool) (config("flow.document_types.{$type}.versions") ?? false);
    }

    /** Versioned documents keep their history: no delete. */
    public static function deletable(string $type): bool
    {
        return ! self::versioned($type);
    }

    /**
     * Important documents and the stage from which their absence is
     * flagged (PLAN.md 4.5: EC and AD from Export Cert, ED from Forwarder).
     *
     * @return array<string, string>
     */
    public static function importantFrom(): array
    {
        return [
            'export_certificate' => StageCatalog::EXPORT_CERT,
            'auction_document' => StageCatalog::EXPORT_CERT,
            'ed_document' => StageCatalog::FORWARDER,
        ];
    }

    /** Where files are kept (private; served only through the app). */
    public static function disk(): string
    {
        return (string) config('flow.documents_disk', 'local');
    }
}
