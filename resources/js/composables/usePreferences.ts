import { router, usePage } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed, reactive } from 'vue';
import type { Locale } from '@/i18n';
import { applyLocale } from '@/i18n';
import { update as updatePreferences } from '@/routes/preferences';
import type {
    Appearance,
    Preferences,
    ResolvedAppearance,
    UiMode,
} from '@/types';

/**
 * Language, theme and Basic/Advanced mode, shared by the whole app.
 *
 * The server sends the saved values with every page (shared prop
 * `preferences`). A change applies at once in the browser, then is saved on
 * the account (signed in) or in a cookie (sign-in pages).
 */
const state = reactive<Preferences>({
    locale: 'en',
    theme: 'system',
    uiMode: 'basic',
});

const COOKIE_DAYS = 365;

function setCookie(name: string, value: string): void {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = COOKIE_DAYS * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
}

function prefersDark(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-color-scheme: dark)').matches
    );
}

export function resolveTheme(theme: Appearance): ResolvedAppearance {
    if (theme === 'system') {
        return prefersDark() ? 'dark' : 'light';
    }

    return theme;
}

function applyTheme(theme: Appearance): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.classList.toggle(
        'dark',
        resolveTheme(theme) === 'dark',
    );
}

/**
 * Called once at start-up with the server's values, and again on every
 * Inertia navigation so a change made on another device is picked up.
 */
export function syncPreferences(preferences: Preferences | undefined): void {
    // Error pages and partial reloads can come without preferences: keep
    // what we have rather than setting the language to undefined.
    if (!preferences?.locale) {
        return;
    }

    state.locale = preferences.locale;
    state.theme = preferences.theme;
    state.uiMode = preferences.uiMode;

    applyLocale(state.locale);
    applyTheme(state.theme);
}

export function watchSystemTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    window
        .matchMedia('(prefers-color-scheme: dark)')
        .addEventListener('change', () => {
            if (state.theme === 'system') {
                applyTheme('system');
            }
        });
}

export type UsePreferencesReturn = {
    locale: ComputedRef<Locale>;
    theme: ComputedRef<Appearance>;
    resolvedTheme: ComputedRef<ResolvedAppearance>;
    uiMode: ComputedRef<UiMode>;
    setLocale: (locale: Locale) => void;
    setTheme: (theme: Appearance) => void;
    setUiMode: (mode: UiMode) => void;
};

export function usePreferences(): UsePreferencesReturn {
    const page = usePage();

    const save = (data: Partial<Record<string, string>>) => {
        if (!page.props.auth?.user) {
            return;
        }

        router.patch(updatePreferences.url(), data, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return {
        locale: computed(() => state.locale),
        theme: computed(() => state.theme),
        resolvedTheme: computed(() => resolveTheme(state.theme)),
        uiMode: computed(() => state.uiMode),

        setLocale(locale) {
            state.locale = locale;
            applyLocale(locale);
            setCookie('locale', locale);
            save({ locale });
        },

        setTheme(theme) {
            state.theme = theme;
            applyTheme(theme);
            setCookie('appearance', theme);
            save({ theme });
        },

        setUiMode(mode) {
            state.uiMode = mode;
            save({ ui_mode: mode });
        },
    };
}
