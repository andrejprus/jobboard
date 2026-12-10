export default {
    extends: ['stylelint-config-recommended-scss'],
    rules: { 'color-no-hex': true, 'color-named': 'never' },
    overrides: [
        {
            files: ['resources/css/themes/*.css'],
            rules: { 'color-no-hex': null },
        },
        {
            files: ['resources/css/app.css', 'resources/css/theme.css', 'resources/css/layouts.css', '.storybook/stories.css'],
            rules: { 'scss/at-rule-no-unknown': [true, { ignoreAtRules: ['apply', 'plugin', 'source', 'theme', 'utility', 'variant'] }] },
        },
    ],
};
