import type { AlertState } from '@/lib/alerts';
import type { Auth } from '@/types/auth';
import type { CarDetails } from '@/types/car';
import type { Stage } from '@/types/stage';
import type { Preferences } from '@/types/ui';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            preferences: Preferences;
            railCollapsed: boolean;
            stages: Stage[];
            drawer: CarDetails | null;
            alertState: AlertState | null;
            flash: {
                toast: {
                    key: string;
                    params?: Record<string, string | number>;
                } | null;
            };
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
