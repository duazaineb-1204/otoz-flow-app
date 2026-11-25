<?php

namespace App\Http\Requests\Dispatch;

use App\Models\DocumentDispatch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Record a dispatch": which papers, how, the courier tracking number,
 * to whom and when (not after today in Japan).
 */
class RecordDispatchRequest extends FormRequest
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
            'documents' => ['required', 'array', 'min:1'],
            'documents.*' => ['string', Rule::in(DocumentDispatch::DOCUMENTS)],
            'method' => ['required', Rule::in(DocumentDispatch::METHODS)],
            'tracking_no' => ['nullable', 'string', 'max:60', 'required_if:method,'.DocumentDispatch::METHOD_COURIER],
            'sent_to' => ['nullable', 'string', 'max:255'],
            'dispatched_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('flow.timezone'))->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['tracking_no.required_if' => __('stage_checks.tracking_needed')];
    }
}
