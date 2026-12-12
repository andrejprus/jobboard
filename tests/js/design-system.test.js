// @vitest-environment node
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { compile } from 'sass-embedded';

const root = new URL('../../', import.meta.url);
const read = (file) => readFileSync(new URL(file, root), 'utf8');

describe('design system source', () => {
    it('serves the shared SCSS entry from Laravel', () => {
        expect(read('resources/views/app.blade.php')).toContain("'resources/scss/app.scss'");
        expect(read('vite.config.js')).toContain("'resources/scss/app.scss'");
    });

    it('compiles semantic tokens and component styles before processing Tailwind', () => {
        const css = read('resources/scss/app.scss');
        const tokens = read('resources/scss/_tokens.scss');
        const palette = read('resources/scss/themes/_light.scss');
        const theme = read('resources/scss/_theme.scss');
        const sass = compile(fileURLToPath(new URL('resources/scss/app.scss', root)), { loadPaths: [fileURLToPath(new URL('node_modules', root))] }).css;
        expect(css).toContain("'themes/light'");
        expect(palette).toMatch(/--ui-color-primary:\s*#2563eb;/i);
        expect(css).toContain("'tokens'");
        expect(css).toContain("'theme'");
        for (const token of ['font-family', 'font-body', 'space-unit', 'border-width', 'radius-md',
            'shadow-overlay', 'motion-standard', 'layer-menu', 'color-selected-bg', 'icon-inline', 'control-height']) {
            expect(tokens).toMatch(new RegExp(`--ui-${token}\\s*:`));
        }
        expect(theme).toMatch(/--breakpoint-md:\s*48rem/);
        expect(sass).toContain('var(--ui-color-focus)');
        expect(sass).toContain('prefers-reduced-motion');
        expect(sass).toContain('@plugin');
        expect(sass).toContain('@theme inline');
    });
});
