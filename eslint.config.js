import eslintConfigPrettier from 'eslint-config-prettier/flat';
import { defineConfig } from 'eslint/config';
import vue from 'eslint-plugin-vue';
import tseslint from 'typescript-eslint';

export default defineConfig([
    ...vue.configs['flat/essential'],
    {
        files: ['**/*.ts'],
        languageOptions: { parser: tseslint.parser },
        plugins: { '@typescript-eslint': tseslint.plugin },
        rules: {
            '@typescript-eslint/no-duplicate-enum-values': 'error',
            '@typescript-eslint/no-import-type-side-effects': 'error',
        },
    },
    {
        files: ['**/*.vue'],
        languageOptions: {
            parserOptions: { parser: tseslint.parser },
        },
        rules: { 'vue/multi-word-component-names': 'off' },
    },
    {
        files: [
            'resources/js/modules/jobs/components/editor/JobApplication.vue',
            'resources/js/modules/jobs/components/editor/JobBasics.vue',
            'resources/js/modules/jobs/components/editor/JobCompensation.vue',
            'resources/js/modules/jobs/components/editor/JobConditions.vue',
            'resources/js/modules/jobs/components/editor/JobQualifications.vue',
        ],
        // Секции редактируют поля общего черновика вакансии, переданного редактором.
        rules: { 'vue/no-mutating-props': ['error', { shallowOnly: true }] },
    },
    {
        files: ['**/*.{js,mjs,ts,vue}'],
        rules: {
            'no-dupe-keys': 'error',
            'no-unreachable': 'error',
            'no-unused-private-class-members': 'error',
        },
    },
    eslintConfigPrettier,
]);
