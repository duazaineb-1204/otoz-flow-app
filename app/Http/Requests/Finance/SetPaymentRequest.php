<?php

namespace App\Http\Requests\Finance;

use App\Services\Flow\StageRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Payment set by hand: Partially Paid (with how much) or Fully Paid, and
 * always why.
 */
class SetPaymentRequest extends FormRequest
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
            'status' => ['required', Rule::in(['partially_paid', StageRules::FULLY_PAID])],
            'percentage' => ['nullable', 'required_if:status,partially_paid', 'integer', 'min:1', 'max:99'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
