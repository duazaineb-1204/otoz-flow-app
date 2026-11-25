<?php

namespace App\Actions\Cars;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\User;
use App\Services\Flow\StageFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Saves one stage field (the design saves each field as it changes) and
 * logs it. The request has already checked the value and that the stage
 * is open for editing (StageFieldAccess).
 */
class UpdateStageField
{
    public function __construct(private Lifecycle $lifecycle) {}

    /**
     * @param  array<string, mixed>  $field  from StageFields
     * @param  mixed  $value  validated; for money: ['amount' => …, 'currency' => …]
     */
    public function handle(Car $car, string $stage, array $field, mixed $value, User $user): void
    {
        DB::transaction(function () use ($car, $stage, $field, $value, $user) {
            $owner = StageFields::owner($car, $field);
            $column = StageFields::column($field);
            $old = $this->describe($owner->getAttribute($column), $field, $owner, $car);

            if ($field['type'] === 'money') {
                $owner->setAttribute($column, $value['amount'] ?? null);
                $owner->setAttribute(StageFields::currencyColumn($field), $value === null ? null : $value['currency']);
            } else {
                $owner->setAttribute($column, $value);
            }

            $this->applySideEffects($field['key'], $owner);

            if (! $owner->isDirty()) {
                return;
            }

            $owner->save();

            $car->activityLogs()->create([
                'user_id' => $user->id,
                'type' => ActivityLog::TYPE_FIELD,
                'stage' => $stage,
                'field' => $field['key'],
                'old_value' => $old,
                'new_value' => $this->describe($owner->getAttribute($column), $field, $owner, $car),
            ]);

            // The recycle claim on a Partially Completed car can close it.
            if ($car->lifecycle_status === Car::LIFECYCLE_PARTIAL) {
                $this->lifecycle->refresh($car, $user);
            }
        });

        $car->refresh();
    }

    /**
     * Values that follow from another: the IC expiry from its issue date and
     * validity; a model that no longer fits a changed make is cleared.
     */
    private function applySideEffects(string $key, mixed $owner): void
    {
        if (in_array($key, ['insp_ship.ic_issue_date', 'insp_ship.ic_validity_months'], true)) {
            $issued = $owner->getAttribute('ic_issue_date');
            $months = $owner->getAttribute('ic_validity_months');

            $owner->setAttribute('ic_expiry_date', $issued && $months
                ? CarbonImmutable::parse($issued)->addMonthsNoOverflow((int) $months)->toDateString()
                : null);
        }

        if ($key === 'car.make_id' && $owner->getAttribute('car_model_id')
            && CarModel::whereKey($owner->getAttribute('car_model_id'))->value('make_id') !== (int) $owner->getAttribute('make_id')) {
            $owner->setAttribute('car_model_id', null);
        }
    }

    /**
     * A value as the activity log shows it.
     *
     * @param  array<string, mixed>  $field
     */
    private function describe(mixed $value, array $field, mixed $owner, Car $car): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Lookups by name, so the history still reads right if an id is reused.
        if ($field['type'] === 'lookup') {
            return ($field['source'])($car)->whereKey($value)->value('name') ?? (string) $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if ($field['type'] === 'money') {
            return $value.' '.$owner->getAttribute(StageFields::currencyColumn($field));
        }

        return (string) $value;
    }
}
