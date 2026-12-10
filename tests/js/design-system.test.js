// @vitest-environment node
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { compile } from 'sass-embedded';

const root = new URL('../../', import.meta.url);
const read = (file) => readFileSync(new URL(file, root), 'utf8');

describe('design system source', () => {
    it('serves the same CSS and Sass from the application and Storybook', () => {
        const app = read('resources/views/app.blade.php');
        const preview = read('.storybook/preview.js');
        expect(app).toContain("'resources/css/app.css'");
        expect(app).toContain("'resources/scss/app.scss'");
        expect(preview).toContain('../resources/scss/app.scss');
        expect(read('.storybook/stories.css')).toContain('../resources/css/app.css');
    });

    it('uses the same properties in both build pipelines', () => {
        const css = read('resources/css/app.css');
        const tokens = read('resources/css/tokens.css');
        const palette = read('resources/css/themes/light.css');
        const theme = read('resources/css/theme.css');
        const sass = compile(fileURLToPath(new URL('resources/scss/app.scss', root))).css;
        expect(css).toContain('./themes/light.css');
        expect(palette).toMatch(/--ui-color-primary:\s*#2563eb;/i);
        expect(css).toContain('./tokens.css');
        expect(css).toContain('./theme.css');
        for (const token of ['font-family', 'font-body', 'space-unit', 'border-width', 'radius-md',
            'shadow-overlay', 'motion-standard', 'layer-menu', 'color-selected-bg', 'icon-inline', 'control-height']) {
            expect(tokens).toMatch(new RegExp(`--ui-${token}\\s*:`));
        }
        expect(theme).toMatch(/--breakpoint-md:\s*48rem/);
        expect(sass).toContain('var(--ui-color-focus)');
        expect(sass).toContain('prefers-reduced-motion');
        expect(sass).not.toMatch(/@(?:apply|tailwind|theme|plugin|source|variant)\b/);
    });
});
