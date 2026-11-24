import type { Locale } from '@/i18n';

export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type UiMode = 'basic' | 'advanced';

export type Preferences = {
    locale: Locale;
    theme: Appearance;
    uiMode: UiMode;
};
