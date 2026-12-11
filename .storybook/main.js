import { fileURLToPath } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { mergeConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { tablerCatalogPlugin } from '../tools/icons/vite-plugin.mjs';
import { countryFlagAssets } from '../tools/assets/country-flags.mjs';

/**
 * @type {import('@storybook/vue3-vite').StorybookConfig}
 */
const config = {
    stories: ['../stories/**/*.stories.js'],
    staticDirs: [
        { from: '../public/pwa/fonts', to: '/pwa/fonts' },
        { from: '../public/maps', to: '/maps' },
    ],
    core: { disableTelemetry: true },
    framework: {
        name: '@storybook/vue3-vite',
        options: {
            builder: { viteConfigPath: fileURLToPath(new URL('./vite.config.js', import.meta.url)) },
            docgen: 'vue-docgen-api',
        },
    },
    addons: ['@storybook/addon-docs', '@storybook/addon-a11y'],
    async viteFinal(config) {
        return mergeConfig(config, {
            publicDir: false,
            resolve: { alias: { '@': fileURLToPath(new URL('../resources/js', import.meta.url)) } },
            plugins: [tablerCatalogPlugin(), countryFlagAssets(), vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }), tailwindcss()],
        });
    },
};

export default config;
