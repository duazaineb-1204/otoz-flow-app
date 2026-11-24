<?php

namespace App\Http\Requests\Settings;

use App\Support\Preferences;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreferencesUpdateRequest extends FormRequest
{
    /**
     * Any field may be sent on its own (the top-bar toggles send one).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'locale' => ['sometimes', 'required', Rule::in(Preferences::LOCALES)],
            'theme' => ['sometimes', 'required', Rule::in(Preferences::THEMES)],
            'ui_mode' => ['sometimes', 'required', Rule::in(Preferences::UI_MODES)],
        ];
    }
}
