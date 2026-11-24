import { createI18n } from 'vue-i18n';
import en from '@/locales/en.json';
import ja from '@/locales/ja.json';

export type Locale = 'en' | 'ja';

export const LOCALES: Locale[] = ['en', 'ja'];

export const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    messages: { en, ja },
});

/**
 * Switch the UI language and keep <html lang> in step (screen readers and
 * Japanese line breaking use it).
 */
export function applyLocale(locale: Locale): void {
    i18n.global.locale.value = locale;

    if (typeof document !== 'undefined') {
        document.documentElement.lang = locale;
    }
}
