<?php

namespace App\Http\Requests\Inland;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The car reached the yard: the day (Japan time, not after today) and
 * which yard.
 */
class RecordYardArrivalRequest extends FormRequest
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
        $today = now(config('flow.timezone'))->toDateString();

        return [
            'received_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'yard_id' => ['required', 'integer', Rule::exists('yards', 'id')->where('is_active', true)],
        ];
    }

    /** The arrival day as a moment: start of that day in Japan. */
    public function receivedAt(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->validated('received_at'), config('flow.timezone'))->startOfDay();
    }
}
