import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(async ({ mode }) => ({
    plugins: [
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
    optimizeDeps: {
        include: ['@tiptap/vue-3', '@tiptap/starter-kit', '@tiptap/extension-link', 'vue-i18n/dist/vue-i18n.runtime.esm-bundler.js'],
    },
    build: {
        license: true,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
}));
