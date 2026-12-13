export default {
    extends: ['stylelint-config-recommended-scss'],
    rules: { 'color-no-hex': true, 'color-named': 'never' },
    overrides: [
        {
            files: ['resources/scss/themes/*.scss', 'resources/scss/documents/_tokens.scss'],
            rules: { 'color-no-hex': null },
        },
        {
            files: ['resources/scss/_tailwind.scss', 'resources/scss/_theme.scss', 'resources/scss/layouts/_public.scss'],
            rules: { 'scss/at-rule-no-unknown': [true, { ignoreAtRules: ['apply', 'plugin', 'source', 'theme', 'utility', 'variant'] }] },
        },
    ],
};
