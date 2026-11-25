<?php

namespace App\Http\Requests\Inland;

use App\Models\InlandRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Send (or re-send to another company) the inland request. Separate
 * parties need both a sender and a receiver.
 */
class SendInlandRequestRequest extends FormRequest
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
            'inland_company_id' => ['required', 'integer', Rule::exists('inland_companies', 'id')->where('is_active', true)],
            'party_mode' => ['required', Rule::in(InlandRequest::MODES)],
            'sender_name' => ['nullable', 'required_if:party_mode,'.InlandRequest::MODE_SEPARATE, 'string', 'max:120'],
            'receiver_name' => ['nullable', 'required_if:party_mode,'.InlandRequest::MODE_SEPARATE, 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
