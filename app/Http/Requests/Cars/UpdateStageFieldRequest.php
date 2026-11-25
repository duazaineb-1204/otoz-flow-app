<?php

namespace App\Http\Requests\Cars;

use App\Models\Car;
use App\Services\Flow\CarState;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageFields;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * One stage field: { field: "<scope>.<field>", value }. The value is checked
 * against the field's type and allowed values (StageFields), and the stage
 * must be open for editing.
 */
class UpdateStageFieldRequest extends FormRequest
{
    /** @var array<string, mixed>|null */
    private ?array $definition = null;

    public function authorize(): bool
    {
        // Completed's claims stay open on a Partially Completed car.
        $ability = $this->route('stage') === StageCatalog::COMPLETED ? 'workClaims' : 'update';

        return $this->user()->can($ability, $this->route('car'));
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        if ($this->definition === null) {
            try {
                $this->definition = StageFields::find((string) $this->route('stage'), (string) $this->input('field'));
            } catch (InvalidArgumentException) {
                $this->definition = [];
            }
        }

        return $this->definition;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $field = $this->definition();
        $keys = array_column(StageFields::forStage((string) $this->route('stage')), 'key');

        $rules = ['field' => ['required', 'string', Rule::in($keys)]];

        if ($field === []) {
            return $rules;
        }

        /** @var Car $car */
        $car = $this->route('car');
        $currencies = array_keys(config('flow.currencies'));

        return [...$rules, ...match ($field['type']) {
            'select' => ['value' => ['nullable', Rule::in($field['options'])]],
            'yesno' => ['value' => ['nullable', Rule::in(StageFields::YES_NO)]],
            'bool' => ['value' => ['nullable', 'boolean']],
            'check' => ['value' => ['required', 'boolean']],
            'date' => ['value' => ['nullable', 'date_format:Y-m-d']],
            'email' => ['value' => ['nullable', 'string', 'email', 'max:'.($field['max'] ?? 255)]],
            'number' => ['value' => ['nullable', 'integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 9999999)]],
            'lookup' => ['value' => ['nullable', 'integer', Rule::in(array_column(StageFields::options($field, $car), 'value'))]],
            'money' => [
                'value' => ['nullable', 'array'],
                'value.amount' => ['required_with:value', 'numeric', 'min:0', 'max:9999999999'],
                'value.currency' => ['required_with:value', Rule::in($currencies)],
            ],
            // Identity: Edit identity. Payment: "Set by hand" (PaymentController).
            'identity', 'payment' => ['value' => ['prohibited']],
            default => ['value' => ['nullable', 'string', 'max:'.($field['max'] ?? 255)]],
        }];
    }

    /**
     * The stage must be open for this field, and yen stay whole.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $field = $this->definition();

            if ($validator->errors()->isNotEmpty() || $field === []) {
                return;
            }

            /** @var Car $car */
            $car = $this->route('car');
            $state = CarStateBuilder::for($car);
            $lock = StageFields::lockReason($field, (string) $this->route('stage'), $car, StageRules::for($state), $state);

            if ($lock !== null) {
                $validator->errors()->add('value', __('stage_locks.'.$lock));

                return;
            }

            $value = $this->input('value');

            if ($field['type'] === 'date' && is_string($value) && $value !== '') {
                $this->checkDateOrder($validator, $field, $value, $state);
            }

            if (str_starts_with($field['key'], 'bl_release.')) {
                $this->checkBlRelease($validator, $field['key'], $value, $state);
            }

            if ($field['type'] === 'money' && is_array($value)
                && config('flow.currencies.'.($value['currency'] ?? '').'.decimals') === 0
                && floor((float) $value['amount']) != (float) $value['amount']) {
                $validator->errors()->add('value.amount', __('Yen amounts are whole numbers.'));
            }
        }];
    }

    /**
     * Date order (StageFields options): `notFuture` (not after today in
     * Japan), `after` / `before` another date field already saved.
     *
     * @param  array<string, mixed>  $field
     */
    private function checkDateOrder(Validator $validator, array $field, string $value, CarState $state): void
    {
        if (($field['notFuture'] ?? false) && $value > now(config('flow.timezone'))->toDateString()) {
            $validator->errors()->add('value', __('stage_dates.not_future'));

            return;
        }

        foreach (['after' => fn ($other) => $value > $other, 'before' => fn ($other) => $value < $other] as $option => $holds) {
            if (! isset($field[$option])) {
                continue;
            }

            [$scope, $name] = explode('.', $field[$option], 2);
            $other = $scope === 'car' ? $state->carField($name) : $state->field($scope, $name);

            if (is_string($other) && $other !== '' && ! $holds($other)) {
                $validator->errors()->add('value', __("stage_dates.{$option}", [
                    'other' => __("stage_dates.labels.{$field[$option]}"),
                ]));
            }
        }
    }

    /**
     * BL Release (PLAN.md 4.3; reference NewTaskController): a courier
     * dispatch needs its tracking ID (it can't be cleared, and the BL
     * can't be marked dispatched or delivered without it), and
     * "Surrendered" goes with the Surrender method only.
     */
    private function checkBlRelease(Validator $validator, string $key, mixed $value, CarState $state): void
    {
        $now = fn (string $name) => $key === "bl_release.{$name}" ? $value : $state->field(StageCatalog::BL_RELEASE, $name);
        $method = $now('bl_dispatch_method');
        $delivery = $now('bl_delivery_status');
        $sent = in_array($delivery, ['dispatched', 'delivered'], true);

        $problem = match (true) {
            $method === StageRules::METHOD_COURIER && blank($now('bl_courier_tracking_id'))
                && ($key === 'bl_release.bl_courier_tracking_id' || $sent) => 'tracking_needed',
            $delivery === 'surrendered' && $method !== StageRules::METHOD_SURRENDER => 'surrender_only',
            $method === StageRules::METHOD_SURRENDER && $sent => 'not_for_surrender',
            default => null,
        };

        if ($problem !== null) {
            $validator->errors()->add('value', __("stage_checks.{$problem}"));
        }
    }

    /**
     * The value to store: empty text as null, booleans as booleans.
     */
    public function value(): mixed
    {
        $value = $this->validated('value');
        $type = $this->definition()['type'];

        return match (true) {
            $value === null => null,
            in_array($type, ['bool', 'check'], true) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            $type === 'number', $type === 'lookup' => (int) $value,
            $type === 'select' && is_numeric($value) && is_int($this->definition()['options'][0] ?? null) => (int) $value,
            default => $value,
        };
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('value');

        if (is_string($value)) {
            $value = trim($value) === '' ? null : trim($value);
        }

        if (is_array($value) && (($value['amount'] ?? null) === null || ($value['amount'] ?? '') === '')) {
            $value = null;
        }

        $this->merge(['value' => $value]);
    }
}
