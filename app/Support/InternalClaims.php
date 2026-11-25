<?php

namespace App\Support;

use App\Models\Car;

/**
 * Internal claims before a car is Fully Completed (PLAN.md 4.4; reference
 * LifecycleService::internalWorkSummary): the recycle claim, delay and
 * rebate claims, and the shaken claim when the car had shaken.
 *
 * Delay and rebate count as done at Received / Completed / Not applicable,
 * shaken at Claimed / Completed / Not applicable. Recycle is done with the
 * fee, application date and payment received, or once the application is
 * submitted or completed.
 */
final class InternalClaims
{
    /** @var array<string, list<string>> */
    public const STATUSES = [
        'delay' => ['pending', 'received', 'completed', 'not_applicable'],
        'rebate' => ['pending', 'received', 'completed', 'not_applicable'],
        'shaken' => ['pending', 'claimed', 'completed', 'not_applicable'],
    ];

    /** @var array<string, list<string>> */
    private const DONE = [
        'delay' => ['received', 'completed', 'not_applicable'],
        'rebate' => ['received', 'completed', 'not_applicable'],
        'shaken' => ['claimed', 'completed', 'not_applicable'],
    ];

    private function __construct(private readonly Car $car) {}

    public static function for(Car $car): self
    {
        return new self($car);
    }

    /** Shaken is claimed only for cars that had it. */
    public function shakenApplies(): bool
    {
        return $this->car->has_shaken === true;
    }

    public function recycleDone(): bool
    {
        $closing = $this->car->closing;

        if ($closing === null) {
            return false;
        }

        return ($closing->recycle_fee !== null && $closing->recycle_app_date !== null && $closing->recycle_payment_received === 'received')
            || in_array($closing->recycle_app_status, ['submitted', 'completed'], true);
    }

    public function done(string $claim): bool
    {
        if ($claim === 'recycle') {
            return $this->recycleDone();
        }

        if ($claim === 'shaken' && ! $this->shakenApplies()) {
            return true;
        }

        return in_array($this->car->getAttribute("{$claim}_claim_status"), self::DONE[$claim], true);
    }

    /**
     * The claims still open, in order.
     *
     * @return list<string>
     */
    public function pending(): array
    {
        return array_values(array_filter(['recycle', ...Car::CLAIMS], fn (string $claim) => ! $this->done($claim)));
    }

    public function complete(): bool
    {
        return $this->pending() === [];
    }

    /**
     * What the claims checklist shows.
     *
     * @return array{claims: array<string, array{status: string|null, done: bool, applies: bool, options: list<string>}>, recycleDone: bool, pending: list<string>}
     */
    public function summary(): array
    {
        $claims = [];

        foreach (Car::CLAIMS as $claim) {
            $claims[$claim] = [
                'status' => $this->car->getAttribute("{$claim}_claim_status"),
                'done' => $this->done($claim),
                'applies' => $claim !== 'shaken' || $this->shakenApplies(),
                'options' => self::STATUSES[$claim],
            ];
        }

        return ['claims' => $claims, 'recycleDone' => $this->recycleDone(), 'pending' => $this->pending()];
    }
}
