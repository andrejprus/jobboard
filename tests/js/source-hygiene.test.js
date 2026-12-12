// @vitest-environment node
// Static checks over the frontend sources and the Tailwind entry: these guard the fixes for
// F3 (one API client, cookie auth) and F11 (Tailwind v4 + official plugins, no removed classes).
import { describe, it, expect, vi } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { compile } from 'sass-embedded';
import { readTablePreferences, tablePreferenceKey, writeTablePreferences } from '../../resources/js/components/tables/tableViewPreferences';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const JS = path.join(ROOT, 'resources/js');

function walk(dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
        const full = path.join(dir, e.name);
        return e.isDirectory() ? walk(full) : [full];
    });
}

const sources = walk(JS).filter((f) => /\.(js|ts|vue)$/.test(f) && !f.split(path.sep).includes('tests'))
    .map((f) => ({ rel: path.relative(ROOT, f).split(path.sep).join('/'), text: fs.readFileSync(f, 'utf8') }));
const templates = sources.filter((s) => s.rel.endsWith('.vue'));

describe('frontend sources', () => {
    it('regression: views call the shared api client with /api-relative paths and no Authorization header', () => {
        expect(sources.length).toBeGreaterThan(20);
        const offenders = [];
        for (const { rel, text } of sources) {
            if (!['resources/js/api/client.ts', 'resources/js/api/errors.ts'].includes(rel) && /^import\s+(?!type\b)[^;]+?from\s+['"]axios['"]/m.test(text)) offenders.push(`${rel}: imports axios`);
            // Browser storage allows display preferences and the sign-out pending flag.
            const withoutInterfacePreferences = rel === 'resources/js/stores/language.js'
                ? text.replace(/localStorage\.(?:(?:getItem|removeItem)\('jobboard-locale'\)|setItem\('jobboard-locale', code\))/g, '')
                : text;
            const withoutColumnPreferences = rel === 'resources/js/components/tables/tableViewPreferences.js'
                && text.includes('`jobboard:table:v1:${encodeURIComponent(userId)}:${encodeURIComponent(tableKey)}`')
                ? withoutInterfacePreferences
                    .replace('localStorage.getItem(key)', '')
                    .replace(/const value = JSON\.stringify\(normalizeTablePreferences\(preferences, columns\)\);\s*if \(value\.length > storageLengthLimit\) return false;\s*localStorage\.setItem\(key, value\)/, '')
                : withoutInterfacePreferences;
            const withoutRecentIcons = rel === 'resources/js/components/icon-picker/IconPicker.vue'
                && text.includes("const recentKey = 'jobboard:recent-icon-codes';")
                && text.includes('const next = [icon.code, ...recents.value.map(({ code }) => code).filter((code) => code !== icon.code)].slice(0, recentLimit);')
                ? withoutColumnPreferences
                    .replace('localStorage.getItem(recentKey)', '')
                    .replace('localStorage.setItem(recentKey, JSON.stringify(next))', '')
                : withoutColumnPreferences;
            const withoutWorkspacePreferences = rel === 'resources/js/components/navigation/WorkspaceNavigationSearch.vue'
                && text.includes('`jobboard:workspace-menu:v1:${accountId}:${audience}')
                ? withoutRecentIcons
                    .replace('localStorage.getItem(preferenceKey.value)', '')
                    .replace(/localStorage\.setItem\(preferenceKey\.value,\s*JSON\.stringify\(\{\s*pinned: pinned\.value\.filter\(\(id\) => byId\.value\.has\(id\)\),\s*recent: recent\.value\.filter\(\(id\) => byId\.value\.has\(id\)\),\s*\}\)\)/, '')
                : withoutRecentIcons;
            const withoutLogoutFlag = rel === 'resources/js/stores/auth.js'
                && text.includes("export const logoutMarker = 'jobboard-logout-pending';")
                ? withoutWorkspacePreferences.replace(/localStorage\.(?:getItem\(logoutMarker\)|setItem\(logoutMarker, '1'\)|removeItem\(logoutMarker\))/g, '')
                : withoutWorkspacePreferences;
            if (/localStorage\.[a-zA-Z]/.test(withoutLogoutFlag)) offenders.push(`${rel}: uses localStorage`);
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

    it('stores only table presentation keys and supports existing scoped column preferences', () => {
        const storage = new Map();
        vi.stubGlobal('localStorage', {
            getItem: (key) => storage.get(key) ?? null,
            setItem: (key, value) => storage.set(key, value),
        });
        try {
            const key = tablePreferenceKey(7, 'admin.catalog.users');
            const columns = [{ id: 'id', enableHiding: false, enablePinning: true }, { id: 'status', enableHiding: true, enablePinning: true }];
            storage.set(key, JSON.stringify({ order: ['status', 'id'], hidden: ['status', 'id'], search: 'private' }));
            const presentation = { order: ['status', 'id'], hidden: ['status'], density: 'comfortable' };
            expect(readTablePreferences(key, columns)).toEqual({ ...presentation, views: [], active: '' });
            expect(readTablePreferences(tablePreferenceKey(8, 'admin.catalog.users'), columns).order).toEqual([]);
            expect(readTablePreferences(tablePreferenceKey(7, 'admin.catalog.jobs'), columns).order).toEqual([]);
            expect(writeTablePreferences(key, {
                ...presentation, query: { search: 'private' }, sort: 'id', rows: [{ id: 1 }],
                views: [
                    { ...presentation, name: 'Audit', order: ['private', ...presentation.order], hidden: ['id', ...presentation.hidden],
                        filters: { query: 'private' }, page: 5, server: { sensitive: true } },
                    { ...presentation, name: 'audit' },
                    { ...presentation, name: 'private@example.test' },
                ],
                active: 'Audit',
            }, columns)).toBe(true);
            expect(JSON.parse(storage.get(key))).toEqual({ ...presentation, views: [{ name: 'Audit', ...presentation }], active: 'Audit' });
            expect(writeTablePreferences(key, {
                ...presentation, sizes: { id: 'wide', status: 'invalid', unknown: 'narrow' }, pinned: 'status',
                views: [{ ...presentation, name: 'Pinned', sizes: { id: 'narrow' }, pinned: 'id' }], active: 'Pinned',
            }, columns)).toBe(true);
            expect(readTablePreferences(key, columns)).toEqual({
                ...presentation, sizes: { id: 'wide' }, active: '',
                views: [{ ...presentation, name: 'Pinned', sizes: { id: 'narrow' }, pinned: 'id' }],
            });
            storage.set(key, '{');
            expect(readTablePreferences(key, columns)).toEqual({ order: [], hidden: [], density: 'comfortable', views: [], active: '' });
            vi.stubGlobal('localStorage', {
                getItem: () => { throw new Error('Storage disabled'); },
                setItem: () => { throw new Error('Storage disabled'); },
            });
            expect(readTablePreferences(key, columns)).toEqual({ order: [], hidden: [], density: 'comfortable', views: [], active: '' });
            expect(writeTablePreferences(key, presentation, columns)).toBe(false);
        } finally {
            vi.unstubAllGlobals();
        }
    });
});

describe('Tailwind v4 setup', () => {
    const css = compile(path.join(ROOT, 'resources/scss/app.scss'), { loadPaths: [path.join(ROOT, 'node_modules')] }).css;

    it('regression: the SCSS entry loads the forms and typography plugins and no template uses removed v3 classes', async () => {
        expect(css).toContain("@import 'tailwindcss' source(none);");
        expect(css).toContain("@plugin '@tailwindcss/forms';");
        expect(css).toContain("@plugin '@tailwindcss/typography';");

        const removed = /\b(ring-opacity-\d+|bg-opacity-\d+|text-opacity-\d+|border-opacity-\d+|flex-shrink-0|flex-grow)\b/;
        expect(templates.filter(({ text }) => removed.test(text)).map((t) => t.rel)).toEqual([]);

        // Tailwind's own compiler: `prose` (typography) and `ring-black/5` exist, `ring-opacity-5` does not
        const twn = await import(pathToFileURL(path.join(ROOT, 'node_modules/@tailwindcss/node/dist/index.mjs')).href);
        const ds = await twn.__unstable__loadDesignSystem(css, { base: path.join(ROOT, 'resources/scss') });
        const [prose, ringBlack, ringOpacity] = ds.candidatesToCss(['prose', 'ring-black/5', 'ring-opacity-5']);
        expect(prose).toContain('--tw-prose-body');
        expect(ringBlack).toBeTruthy();
        expect(ringOpacity).toBeNull();
    });

    it('the forms plugin styles bordered inputs and semantic base styles are present', async () => {
        const twn = await import(pathToFileURL(path.join(ROOT, 'node_modules/@tailwindcss/node/dist/index.mjs')).href);
        const compiler = await twn.compile(css, { base: path.join(ROOT, 'resources/scss'), onDependency: () => {} });
        const out = compiler.build(['border-gray-300', 'rounded-md']);
        // @tailwindcss/forms gives text inputs a border, so `border-gray-300 rounded-md` inputs are no longer borderless
        expect(out).toMatch(/\[type=['"]?text['"]?\][^{]*\{[^}]*border-width:\s*1px/);
        const sass = compile(path.join(ROOT, 'resources/scss/app.scss'), { loadPaths: [path.join(ROOT, 'node_modules')] }).css;
        expect(sass).toContain('border-color: var(--ui-color-border)');
        expect(sass).toMatch(/button:not\(:disabled\)[\s\S]*cursor: pointer/);
        expect(sass).toMatch(/::placeholder[\s\S]*color: var\(--ui-color-text-muted\)/);
    });
});
