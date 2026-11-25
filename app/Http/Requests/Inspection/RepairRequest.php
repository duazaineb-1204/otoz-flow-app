<?php

namespace App\Http\Requests\Inspection;

use App\Services\Flow\StageRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The open repair: costs, date, notes and the customer's answer. Only the
 * keys sent are saved.
 */
class RepairRequest extends FormRequest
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
        $currencies = array_keys(config('flow.currencies'));
        $today = now(config('flow.timezone'))->toDateString();

        return [
            'quoted_cost' => ['sometimes', 'nullable', 'array'],
            'quoted_cost.amount' => ['required_with:quoted_cost', 'numeric', 'min:0', 'max:9999999999'],
            'quoted_cost.currency' => ['required_with:quoted_cost', Rule::in($currencies)],
            'actual_cost' => ['sometimes', 'nullable', 'array'],
            'actual_cost.amount' => ['required_with:actual_cost', 'numeric', 'min:0', 'max:9999999999'],
            'actual_cost.currency' => ['required_with:actual_cost', Rule::in($currencies)],
            'repair_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'customer_approval' => ['sometimes', 'nullable', Rule::in([StageRules::YES, StageRules::NO])],
        ];
    }
}
