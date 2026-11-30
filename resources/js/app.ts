import { createInertiaApp, router } from '@inertiajs/vue3';
import {
    syncPreferences,
    watchSystemTheme,
} from '@/composables/usePreferences';
import { i18n } from '@/i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { needsFullReload } from '@/lib/hmr';
import type { Preferences } from '@/types';

const appName = import.meta.env.VITE_APP_NAME || 'OTOZ Flow';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp(app, { page }) {
        syncPreferences(page.props.preferences as Preferences);
        app.use(i18n);
    },
    progress: {
        color: '#2563eb',
    },
});

// Pick up a language or theme saved on another device.
router.on('navigate', (event) => {
    syncPreferences(event.detail.page.props.preferences as Preferences);
});

watchSystemTheme();

// Development: reload the tab when the always-mounted shell changes,
// instead of hot-swapping it (see lib/hmr.ts).
if (import.meta.hot) {
    import.meta.hot.on('vite:beforeUpdate', (payload) => {
        if (needsFullReload(payload.updates)) {
            window.location.reload();
        }
    });
}
