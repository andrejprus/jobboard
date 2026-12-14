import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { serverViews } from './tools/views/compile.mjs';
import { pwaAssets, pwaStyles } from './tools/assets/pwa-styles.mjs';
import { documentStyles } from './tools/assets/document-styles.mjs';
import { lucideCatalogPlugin } from './tools/icons/vite-plugin.mjs';
import { countryFlagAssets } from './tools/assets/country-flags.mjs';

export default defineConfig(async ({ mode }) => ({
    ...(mode === 'capacitor' ? { base: './' } : {}),
    plugins: [
        serverViews(),
        lucideCatalogPlugin(),
        countryFlagAssets(),
        laravel({
            input: ['resources/scss/app.scss', 'resources/js/app.js'],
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
        pwaStyles(),
        documentStyles(),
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
        __VUE_I18N_LEGACY_API__: false,
        __VUE_I18N_FULL_INSTALL__: false,
        __INTLIFY_DROP_MESSAGE_COMPILER__: true,
        __INTLIFY_PROD_DEVTOOLS__: false,
    },
    optimizeDeps: {
        include: ['vue-i18n/dist/vue-i18n.runtime.esm-bundler.js'],
    },
    build: {
        target: ['chrome111', 'edge111', 'firefox128', 'safari16.4', 'ios16.4'],
        license: true,
        rolldownOptions: { external: pwaAssets },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
}));
