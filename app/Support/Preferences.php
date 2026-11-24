<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Language, theme and Basic/Advanced mode.
 *
 * Signed-in users keep them on their account, so they follow them to any
 * device. Guests (login, invitation pages) get them from cookies the
 * browser sets.
 */
final class Preferences
{
    public const LOCALES = ['en', 'ja'];

    public const THEMES = ['light', 'dark', 'system'];

    public const UI_MODES = ['basic', 'advanced'];

    public const LOCALE_COOKIE = 'locale';

    public const THEME_COOKIE = 'appearance';

    /**
     * @return array{locale: string, theme: string, uiMode: string}
     */
    public static function for(Request $request): array
    {
        $user = $request->user();

        if ($user instanceof User) {
            return [
                'locale' => self::pick($user->locale, self::LOCALES, 'en'),
                'theme' => self::pick($user->theme, self::THEMES, 'system'),
                'uiMode' => self::pick($user->ui_mode, self::UI_MODES, 'basic'),
            ];
        }

        return [
            'locale' => self::pick($request->cookie(self::LOCALE_COOKIE), self::LOCALES, 'en'),
            'theme' => self::pick($request->cookie(self::THEME_COOKIE), self::THEMES, 'system'),
            'uiMode' => 'basic',
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }
}
