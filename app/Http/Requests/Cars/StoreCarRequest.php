<?php

namespace App\Http\Requests\Cars;

use App\Models\Car;
use App\Models\CarModel;
use App\Models\Port;
use App\Support\ChassisNo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add Car (design: 7 sections). Essentials are required; everything else
 * can be filled later on the stages. Price rules follow the reference:
 * nothing is converted between currencies.
 */
class StoreCarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Car::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $currencies = array_keys(config('flow.currencies'));
        $active = fn (string $table) => Rule::exists($table, 'id')->where('is_active', true);

        return [
            // Essentials
            'folder_no' => ['required', 'string', 'max:20', Rule::unique('cars', 'folder_no')],
            'reference_no' => ['required', 'string', 'max:60'],
            'purchase_date' => ['required', 'date', 'before_or_equal:today'],
            'make_id' => ['required', 'integer', $active('makes')],
            'car_model_id' => ['nullable', 'integer', $active('car_models')],
            'chassis_no' => ['required', 'string', 'max:40', Rule::unique('cars', 'chassis_no')],

            // Purchase
            'purchase_source' => ['nullable', Rule::in(array_keys(config('flow.purchase_sources')))],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'purchase_currency' => ['required', Rule::in($currencies)],
            'sale_price' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'sale_currency' => ['nullable', 'required_with:sale_price', Rule::in($currencies)],
            'auction_site_id' => ['nullable', 'integer', $active('auction_sites')],
            'lot_no' => ['nullable', 'string', 'max:40'],
            'pos_no' => ['nullable', 'string', 'max:40'],

            // Vehicle
            'destination_country_id' => ['nullable', 'integer', $active('countries')],
            'dealer_id' => ['nullable', 'integer', $active('dealers')],
            'import_rule' => ['nullable', Rule::in(['verified', 'pending'])],
            'registration_year' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'manufacture_month' => ['nullable', 'integer', 'between:1,12'],
            'mileage_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],

            // Specs & appearance
            'model_code' => ['nullable', 'string', 'max:40'],
            'engine_cc' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'fuel_type' => ['nullable', Rule::in(array_keys(config('flow.fuel_types')))],
            'transmission' => ['nullable', Rule::in(array_keys(config('flow.transmissions')))],
            'steering' => ['nullable', Rule::in(array_keys(config('flow.steering')))],
            'drive' => ['nullable', Rule::in(array_keys(config('flow.drive')))],
            'exterior_colour' => ['nullable', 'string', 'max:40'],
            'interior_colour' => ['nullable', 'string', 'max:40'],
            'doors' => ['nullable', 'integer', 'between:1,9'],
            'seats' => ['nullable', 'integer', 'between:1,60'],

            // Auction & shipping
            'shipping_agent_id' => ['nullable', 'integer', $active('shipping_agents')],
            'yard_id' => ['nullable', 'integer', $active('yards')],
            'load_port_id' => [
                'nullable', 'integer',
                Rule::exists('ports', 'id')->where('is_active', true)->where('kind', Port::KIND_LOAD),
            ],

            // Accessories and special case
            'accessories' => ['array'],
            'accessories.*' => ['distinct', Rule::in(array_keys(config('flow.accessories')))],
            'inspection_override' => ['boolean'],
            'has_shaken' => ['boolean'],
        ];
    }

    /**
     * Field names as the form shows them, for messages like "The make field
     * is required." instead of "The make id field …".
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'folder_no' => __('folder number'),
            'reference_no' => __('reference number'),
            'make_id' => __('make'),
            'car_model_id' => __('model'),
            'chassis_no' => __('chassis number'),
            'purchase_currency' => __('currency'),
            'sale_currency' => __('sale currency'),
            'auction_site_id' => __('auction site'),
            'destination_country_id' => __('destination country'),
            'dealer_id' => __('dealer'),
            'mileage_km' => __('mileage'),
            'engine_cc' => __('engine size'),
            'shipping_agent_id' => __('shipping agent'),
            'yard_id' => __('yard'),
            'load_port_id' => __('port of loading'),
            'accessories.*' => __('accessory'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'folder_no.unique' => __('Another car already has this folder number.'),
            'chassis_no.unique' => __('Another car already has this chassis number.'),
            'purchase_date.before_or_equal' => __('The purchase date cannot be in the future.'),
        ];
    }

    /**
     * Checks across fields: the model belongs to the make; yen are whole;
     * a sale price in the purchase currency is above the purchase price.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->getData();

            if (! empty($data['car_model_id'])
                && CarModel::whereKey($data['car_model_id'])->value('make_id') !== (int) $data['make_id']) {
                $validator->errors()->add('car_model_id', __('This model is not one of the chosen make.'));
            }

            foreach (['purchase' => 'purchase_price', 'sale' => 'sale_price'] as $kind => $field) {
                $currency = $data["{$kind}_currency"] ?? null;

                if (isset($data[$field], $currency) && config("flow.currencies.{$currency}.decimals") === 0
                    && floor((float) $data[$field]) != (float) $data[$field]) {
                    $validator->errors()->add($field, __('Yen amounts are whole numbers.'));
                }
            }

            if (isset($data['sale_price'])
                && $data['sale_currency'] === $data['purchase_currency']
                && (float) $data['sale_price'] <= (float) $data['purchase_price']) {
                $validator->errors()->add('sale_price', __('The sale price must be above the purchase price.'));
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $input = collect($this->all())
            ->map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value)
            ->all();

        $input['chassis_no'] = ChassisNo::normalize($input['chassis_no'] ?? null);
        $input['purchase_currency'] ??= config('flow.default_currency');
        $input['accessories'] = array_values(array_filter((array) ($input['accessories'] ?? [])));
        $input['inspection_override'] = filter_var($input['inspection_override'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $input['has_shaken'] = filter_var($input['has_shaken'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (($input['sale_price'] ?? null) !== null) {
            $input['sale_currency'] ??= $input['purchase_currency'];
        }

        $this->replace($input);
    }
}
