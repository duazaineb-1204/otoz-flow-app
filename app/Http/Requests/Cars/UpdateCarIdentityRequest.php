<?php

namespace App\Http\Requests\Cars;

use App\Models\Car;
use App\Support\ChassisNo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit identity: the same uniqueness rules as Add Car, ignoring this car.
 */
class UpdateCarIdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('car'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Car $car */
        $car = $this->route('car');

        return [
            'folder_no' => ['required', 'string', 'max:20', Rule::unique('cars', 'folder_no')->ignore($car->id)],
            'reference_no' => ['required', 'string', 'max:60'],
            'chassis_no' => ['required', 'string', 'max:40', Rule::unique('cars', 'chassis_no')->ignore($car->id)],
            'destination_country_id' => [
                'nullable', 'integer',
                // The current country stays allowed even if since switched off.
                Rule::exists('countries', 'id')->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->orWhere('id', $car->destination_country_id)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'folder_no' => __('folder number'),
            'reference_no' => __('reference number'),
            'chassis_no' => __('chassis number'),
            'destination_country_id' => __('destination country'),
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
        ];
    }

    protected function prepareForValidation(): void
    {
        $trim = fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

        $this->merge([
            'folder_no' => $trim($this->input('folder_no')),
            'reference_no' => $trim($this->input('reference_no')),
            'chassis_no' => ChassisNo::normalize($this->input('chassis_no')),
            'destination_country_id' => $trim($this->input('destination_country_id')),
        ]);
    }
}
