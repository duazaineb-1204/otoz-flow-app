<?php

namespace App\Http\Requests\Inspection;

use App\Services\Flow\StageRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The re-inspection result: passed or failed, when, and what it cost.
 */
class ReinspectionRequest extends FormRequest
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
        return [
            'result' => ['required', Rule::in([StageRules::RESULT_PASS, StageRules::RESULT_FAILED])],
            're_inspection_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('flow.timezone'))->toDateString()],
            're_inspection_cost' => ['required', 'array'],
            're_inspection_cost.amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            're_inspection_cost.currency' => ['required', Rule::in(array_keys(config('flow.currencies')))],
        ];
    }

    public function reinspectedOn(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('re_inspection_date'))->startOfDay();
    }
}
