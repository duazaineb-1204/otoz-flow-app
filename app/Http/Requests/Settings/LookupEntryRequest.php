<?php

namespace App\Http\Requests\Settings;

use App\Support\Lookups\LookupRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Adding or editing one entry of a reference list. The rules come from
 * LookupRegistry, so each list validates its own fields.
 */
class LookupEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-lookups');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return LookupRegistry::rules(
            (string) $this->route('list'),
            $this->all(),
            $this->route('entry') !== null ? (int) $this->route('entry') : null,
        );
    }

    protected function prepareForValidation(): void
    {
        // Trim text; send empty optional fields as null.
        $this->merge(collect($this->all())
            ->map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value)
            ->all());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('This name is already in the list.'),
        ];
    }
}
