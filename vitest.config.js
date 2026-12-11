import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';
import { tablerCatalogPlugin } from './tools/icons/vite-plugin.mjs';
import { countryFlagAssets } from './tools/assets/country-flags.mjs';

// Test-only config: deliberately does NOT load laravel-vite-plugin or production PostCSS, so a test
// run never touches public/hot (EnvKit's running Vite dev server) and never compiles Tailwind.
export default defineConfig({
    plugins: [tablerCatalogPlugin(), countryFlagAssets(), vue()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    test: {
        environment: 'jsdom',
        maxWorkers: '50%',
        include: ['tests/js/**/*.{test,spec}.{js,ts}', 'resources/js/modules/**/tests/**/*.{test,spec}.{js,ts}'],
        setupFiles: ['tests/js/setup.js'],
        css: false,
        // fresh mocks for every test: no call history or implementation leaks between tests
        clearMocks: true,
        mockReset: true,
        restoreMocks: true,
        coverage: {
            provider: 'v8',
            include: ['resources/js/**/*.{js,ts,vue}'],
            exclude: ['resources/js/modules/**/tests/**'],
            reporter: ['text', 'json-summary', 'html'],
        },
    },
});
