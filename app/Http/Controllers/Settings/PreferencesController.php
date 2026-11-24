<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PreferencesUpdateRequest;
use App\Support\Preferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

class PreferencesController extends Controller
{
    /**
     * Settings > Language & look.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/Appearance');
    }

    /**
     * Save language, theme or mode on the account. The theme and language
     * also go into cookies, so the login page matches after signing out.
     */
    public function update(PreferencesUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->forceFill($validated)->save();

        if (isset($validated['locale'])) {
            Cookie::queue(Preferences::LOCALE_COOKIE, $validated['locale'], 60 * 24 * 365);
        }

        if (isset($validated['theme'])) {
            Cookie::queue(Preferences::THEME_COOKIE, $validated['theme'], 60 * 24 * 365);
        }

        return back();
    }
}
