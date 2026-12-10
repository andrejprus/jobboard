// @vitest-environment node
// Static checks over the frontend sources and the Tailwind entry: these guard the fixes for
// F3 (one API client, cookie auth) and F11 (Tailwind v4 + official plugins, no removed classes).
import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { compile } from 'sass-embedded';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const JS = path.join(ROOT, 'resources/js');

function walk(dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
        const full = path.join(dir, e.name);
        return e.isDirectory() ? walk(full) : [full];
    });
}

const sources = walk(JS).filter((f) => /\.(js|ts|vue)$/.test(f) && !f.split(path.sep).includes('tests'))
    .map((f) => ({ rel: path.relative(ROOT, f), text: fs.readFileSync(f, 'utf8') }));
const templates = sources.filter((s) => s.rel.endsWith('.vue'));

describe('frontend sources', () => {
    it('regression: views call the shared api client with /api-relative paths and no Authorization header', () => {
        expect(sources.length).toBeGreaterThan(20);
        const offenders = [];
        for (const { rel, text } of sources) {
            if (!['resources/js/api/client.ts', 'resources/js/api/errors.ts'].includes(rel) && /^import\s+(?!type\b)[^;]+?from\s+['"]axios['"]/m.test(text)) offenders.push(`${rel}: imports axios`);
            // Only the language code and the table column preferences use persistent browser storage.
            const withoutInterfacePreferences = rel === 'resources/js/stores/language.js'
                ? text.replace(/localStorage\.(?:getItem\('jobboard-locale'\)|setItem\('jobboard-locale', code\))/g, '')
                : text;
            const withoutColumnPreferences = rel === 'resources/js/components/tables/UiDataTable.vue'
                && text.includes('`jobboard:table:v1:${encodeURIComponent(auth.user.id)}:${encodeURIComponent(props.tableKey)}`')
                ? withoutInterfacePreferences
                    .replace('localStorage.getItem(key)', '')
                    .replace(/localStorage\.setItem\(storageKey\.value,\s*JSON\.stringify\(\{\s*order: order\.value,\s*hidden: Object\.keys\(visibility\.value\)\.filter\(\(key\) => visibility\.value\[key\] === false\),?\s*\}\)\)/, '')
                : withoutInterfacePreferences;
            if (/localStorage\.[a-zA-Z]/.test(withoutColumnPreferences)) offenders.push(`${rel}: uses localStorage`);
            if (/Authorization|Bearer/.test(text)) offenders.push(`${rel}: sends a bearer token`);
            if (/https?:\/\/(localhost|127\.0\.0\.1)/.test(text)) offenders.push(`${rel}: hardcoded host`);
            // paths are relative to the client's /api baseURL
            if (/api\.(get|post|put|delete)\(\s*[`'"]\/api\//.test(text)) offenders.push(`${rel}: /api/ prefix on an api call`);
            if (/[`'"]\/skills\?query=/.test(text)) offenders.push(`${rel}: unencoded skill query`);
        }
        expect(offenders).toEqual([]);
    });

    it('no view uses a blocking alert()', () => {
        expect(sources.filter(({ text }) => /(^|[^\w.])alert\(/.test(text)).map((s) => s.rel)).toEqual([]);
    });
});

describe('Tailwind v4 setup', () => {
    const css = fs.readFileSync(path.join(ROOT, 'resources/css/app.css'), 'utf8');

    it('regression: app.css loads the forms and typography plugins and no template uses removed v3 classes', async () => {
        expect(css).toContain("@import 'tailwindcss' source(none);");
        expect(css).toContain("@plugin '@tailwindcss/forms';");
        expect(css).toContain("@plugin '@tailwindcss/typography';");

        const removed = /\b(ring-opacity-\d+|bg-opacity-\d+|text-opacity-\d+|border-opacity-\d+|flex-shrink-0|flex-grow)\b/;
        expect(templates.filter(({ text }) => removed.test(text)).map((t) => t.rel)).toEqual([]);

        // Tailwind's own compiler: `prose` (typography) and `ring-black/5` exist, `ring-opacity-5` does not
        const twn = await import(pathToFileURL(path.join(ROOT, 'node_modules/@tailwindcss/node/dist/index.mjs')).href);
        const ds = await twn.__unstable__loadDesignSystem(css, { base: path.join(ROOT, 'resources/css') });
        const [prose, ringBlack, ringOpacity] = ds.candidatesToCss(['prose', 'ring-black/5', 'ring-opacity-5']);
        expect(prose).toContain('--tw-prose-body');
        expect(ringBlack).toBeTruthy();
        expect(ringOpacity).toBeNull();
    });

    it('the forms plugin styles bordered inputs and semantic base styles are present', async () => {
        const twn = await import(pathToFileURL(path.join(ROOT, 'node_modules/@tailwindcss/node/dist/index.mjs')).href);
        const compiler = await twn.compile(css, { base: path.join(ROOT, 'resources/css'), onDependency: () => {} });
        const out = compiler.build(['border-gray-300', 'rounded-md']);
        // @tailwindcss/forms gives text inputs a border, so `border-gray-300 rounded-md` inputs are no longer borderless
        expect(out).toMatch(/\[type=['"]?text['"]?\][^{]*\{[^}]*border-width:\s*1px/);
        const sass = compile(path.join(ROOT, 'resources/scss/app.scss')).css;
        expect(sass).toContain('border-color: var(--ui-color-border)');
        expect(sass).toMatch(/button:not\(:disabled\)[\s\S]*cursor: pointer/);
        expect(sass).toMatch(/::placeholder[\s\S]*color: var\(--ui-color-text-muted\)/);
    });
});
