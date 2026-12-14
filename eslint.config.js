import js from '@eslint/js';
import eslintConfigPrettier from 'eslint-config-prettier/flat';
import { defineConfig } from 'eslint/config';
import vue from 'eslint-plugin-vue';
import globals from 'globals';
import tseslint from 'typescript-eslint';

// При исключении поля из отправляемых данных используется только остаток объекта.
const unusedVariables = ['error', { ignoreRestSiblings: true }];

export default defineConfig([
    js.configs.recommended,
    {
        files: ['**/*.{js,mjs,ts,vue}'],
        rules: {
            'array-callback-return': 'error',
            'no-self-compare': 'error',
            'no-unreachable-loop': 'error',
            'no-unused-expressions': 'error',
            'no-unused-vars': unusedVariables,
            'no-use-before-define': ['error', { functions: false, variables: false }],
            'no-var': 'error',
            'prefer-const': 'error',
        },
    },
    {
        files: ['resources/js/**', 'public/pwa/**', 'tests/**'],
        languageOptions: { globals: globals.browser },
    },
    {
        files: ['*.config.{js,mjs}', 'tools/**', 'tests/**', 'resources/js/**/tests/**'],
        languageOptions: { globals: globals.nodeBuiltin },
    },
    {
        files: ['public/service-worker.js'],
        languageOptions: { globals: globals.serviceworker },
    },
    {
        files: ['**/*.{ts,vue}'],
        extends: [tseslint.configs.recommended],
        rules: {
            // Сохраняем эти проверки и при запуске ESLint без vue-tsc.
            'no-dupe-keys': 'error',
            'no-unreachable': 'error',
            '@typescript-eslint/no-import-type-side-effects': 'error',
            '@typescript-eslint/no-unused-vars': unusedVariables,
        },
    },
    ...vue.configs['flat/essential'],
    {
        files: ['**/*.vue'],
        languageOptions: {
            parserOptions: { parser: tseslint.parser, lib: ['es2022', 'dom', 'dom.iterable'] },
        },
        rules: {
            'vue/multi-word-component-names': 'off',
            'vue/no-undef-components': 'error',
            'vue/no-undef-properties': 'error',
        },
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
    eslintConfigPrettier,
]);
