<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * The only place stage numbers, keys, labels, teams and targets are defined
 * (PLAN.md 4.1). The reference app copied them in five places; here every
 * other class, the frontend (shared prop `stages`) and the tests read this.
 *
 * Numbers and labels follow the reference (current_stage 0–9, Inland as a
 * board column). Plain names, teams and targets (Japan working days) follow
 * the design.
 */
final class StageCatalog
{
    public const CAR_SALE = 'car_sale';

    public const DATA_ENTRY = 'data_entry';

    public const INLAND = 'inland';

    public const EXPORT_CERT = 'export_cert';

    public const INSP_SHIP = 'insp_ship';

    public const FORWARDER = 'forwarder';

    public const FINANCE = 'finance';

    public const BL_RELEASE = 'bl_release';

    public const DOCS_DISPATCH = 'docs_dispatch';

    public const ACCESSORIES = 'accessories';

    public const COMPLETED = 'completed';

    // Why a conditional stage applies (see StageRules::applies()).
    public const WHEN_INSPECTION = 'inspection_required';

    public const WHEN_DISPATCH = 'bl_not_surrendered';

    public const WHEN_ACCESSORIES = 'accessories_required';

    /** @var array<string, Stage>|null */
    private static ?array $stages = null;

    /**
     * All 11 steps in path order.
     *
     * @return array<string, Stage>
     */
    public static function all(): array
    {
        return self::$stages ??= self::build();
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $key): Stage
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("Unknown stage [{$key}].");
    }

    /**
     * The stage a car's `current_stage` number stands for (never Inland).
     */
    public static function forNumber(int $number): Stage
    {
        foreach (self::all() as $stage) {
            if ($stage->number === $number) {
                return $stage;
            }
        }

        throw new InvalidArgumentException("Unknown stage number [{$number}].");
    }

    /**
     * Stages a car may be cancelled in (config flow.cancellable_stages).
     */
    public static function isCancellable(int $number): bool
    {
        return in_array($number, config('flow.cancellable_stages', []), true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function toArray(): array
    {
        return array_values(array_map(fn (Stage $stage) => $stage->toArray(), self::all()));
    }

    /**
     * @return array<string, Stage>
     */
    private static function build(): array
    {
        $stages = [
            new Stage(self::CAR_SALE, 0, 0, 'Car Sale', 'Car bought', ['JP'], 3),
            new Stage(self::DATA_ENTRY, 1, 1, 'Data Entry', 'Car details', ['JP'], 2),
            new Stage(self::INLAND, null, 2, 'Inland', 'Move to yard', ['JP'], 5, alongside: true),
            new Stage(self::EXPORT_CERT, 2, 3, 'Export Cert', 'Export paper', ['JP', 'PK'], 10),
            new Stage(self::INSP_SHIP, 3, 4, 'Insp & Ship', 'Inspect & book', ['JP'], 7, self::WHEN_INSPECTION),
            new Stage(self::FORWARDER, 4, 5, 'Forwarder', 'Shipping agent', ['PK'], 7),
            new Stage(self::FINANCE, 5, 6, 'Finance', 'Payment check', ['PK'], 10),
            new Stage(self::BL_RELEASE, 6, 7, 'BL Release', 'Release BL', ['PK'], 3),
            new Stage(self::DOCS_DISPATCH, 7, 8, 'Docs Dispatch', 'Send papers', ['PK'], 5, self::WHEN_DISPATCH),
            new Stage(self::ACCESSORIES, 8, 9, 'Accessories', 'Send extras', ['JP'], 5, self::WHEN_ACCESSORIES),
            new Stage(self::COMPLETED, 9, 10, 'Completed', 'Close & claims', ['JP'], 10),
        ];

        $byKey = [];

        foreach ($stages as $stage) {
            $byKey[$stage->key] = $stage;
        }

        return $byKey;
    }
}
