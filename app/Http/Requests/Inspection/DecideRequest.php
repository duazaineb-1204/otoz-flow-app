<?php

namespace App\Http\Requests\Inspection;

use App\Services\Flow\StageRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Repair and re-inspect, or re-auction.
 */
class DecideRequest extends FormRequest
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
            'decision' => ['required', Rule::in([StageRules::DECISION_REPAIR, StageRules::DECISION_REAUCTION])],
        ];
    }
}
