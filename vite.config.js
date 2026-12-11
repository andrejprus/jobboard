import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { tablerCatalogPlugin } from './tools/icons/vite-plugin.mjs';
import { countryFlagAssets } from './tools/assets/country-flags.mjs';

export default defineConfig(async ({ mode }) => ({
    plugins: [
        tablerCatalogPlugin(),
        countryFlagAssets(),
        laravel({
            input: ['resources/css/app.css', 'resources/scss/app.scss', 'resources/js/app.js'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
        ...(mode === 'analyze' ? [
            (await import('rollup-plugin-visualizer')).visualizer({
                filename: 'build-analysis/stats.html',
                gzipSize: true,
                brotliSize: true,
            }),
        ] : []),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    define: {
        __INTLIFY_DROP_MESSAGE_COMPILER__: true,
        __INTLIFY_PROD_DEVTOOLS__: false,
    },
    optimizeDeps: {
        include: ['vue-i18n/dist/vue-i18n.runtime.esm-bundler.js'],
    },
    build: {
        target: ['chrome111', 'edge111', 'firefox128', 'safari16.4', 'ios16.4'],
        license: true,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
}));
