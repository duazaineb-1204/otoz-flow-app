import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import * as compiler from 'vue/compiler-sfc';

export default defineConfig({
    server: {
        host: '127.0.0.1',
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        // Client-only rendering, as in the reference: dev SSR gave hydration
        // mismatches on every page (no window/localStorage in Node).
        inertia({ ssr: false }),
        tailwindcss(),
        vue({
            // Avoid an HMR race where the compiler is still null while
            // Wayfinder regenerates route types.
            compiler,
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ],
});
