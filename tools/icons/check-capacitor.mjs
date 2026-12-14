import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';

const read = file => JSON.parse(readFileSync(new URL(file, import.meta.url), 'utf8'));
const dist = '../../build-analysis/capacitor/';
const manifest = read(dist + 'manifest.json');
const identifiers = read('../../resources/js/components/icons/codes.generated.json');
const { icons } = read('../../resources/js/components/icons/catalog.generated.json');
const entry = suffix => manifest['virtual:lucide-icon-' + suffix].file;
const root = new URL('https://localhost/subdirectory/');
// Vite places styles imported by a dynamic chunk in its css array.
const localAssets = Object.values(manifest).flatMap(({ file, css = [] }) => [file, ...css]);
const files = new Map(localAssets.map(file => [
    new URL(file, root).href, fileURLToPath(new URL(dist + file, import.meta.url)),
]));
const unexpectedAssets = new Set();
const buckets = new Set();
const browser = await chromium.launch();
try {
    const page = await browser.newPage({ serviceWorkers: 'block' });
    // Playwright fulfils every request from this build. No HTTP server or external requests.
    await page.route('**/*', route => {
        const request = route.request();
        const url = request.url();
        if (url === root.href) return route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Local</title>' });
        const path = files.get(url);
        if (!path) {
            if (['script', 'stylesheet'].includes(request.resourceType())) unexpectedAssets.add(url);
            return route.abort();
        }
        if (url.includes('lucide-icon-bucket-')) buckets.add(url);
        return route.fulfill({ path });
    });
    await page.goto(root.href);
    const probe = await page.evaluate(async (file) => {
        const { loadIcon } = await import(file);
        for (const unsafe of ['../cloud', 'lucide:../../outside', 'lucide:%2f', 'tabler:<svg>', 'lucide:constructor', 'lucide:unknown-filled']) {
            if (await loadIcon(unsafe)) return false;
        }
        const result = await loadIcon('tabler:acorn');
        return typeof result?.glyph === 'function' && !result.solid;
    }, './' + entry('loader'));
    assert.equal(probe, true);
    assert.ok(buckets.size <= 2, 'The first lookup must not load the catalog');
    const invalid = await page.evaluate(async ({ file, index, entries }) => {
        const { loadIcon, resolveAlias } = await import(file);
        const errors = [];
        for (const [alias, expected] of Object.entries(index)) {
            if (await resolveAlias(alias) !== expected) errors.push(alias);
        }
        for (const [code, solid] of entries) {
            const result = await loadIcon(code);
            if (typeof result?.glyph !== 'function' || result.solid !== solid) errors.push(code);
        }
        return errors;
    }, { file: './' + entry('loader'), index: identifiers, entries: icons.map(({ code, variant }) => [code, variant === 'filled']) });
    assert.deepEqual(invalid, []);
    assert.deepEqual([...unexpectedAssets], []);
    assert.equal(buckets.size, Object.keys(manifest).filter(key => key.startsWith('virtual:lucide-icon-bucket-')).length);
    console.log('LOCAL CAPACITOR ICONS VERIFIED', icons.length, 'variants,', Object.keys(identifiers).length, 'identifiers,', buckets.size, 'buckets');
} finally {
    await browser.close();
}
