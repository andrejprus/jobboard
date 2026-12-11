import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import dynamicImports from '@tabler/icons-vue/dynamic-imports';

const fromRoot = (path) => fileURLToPath(new URL(`../../${path}`, import.meta.url));
const read = (path) => readFileSync(fromRoot(path), 'utf8');
const metadata = JSON.parse(read('node_modules/@tabler/icons/icons.json'));
const version = JSON.parse(read('node_modules/@tabler/icons-vue/package.json')).version;
const registry = read('resources/js/components/icons/registry.ts');
const exportToCode = new Map(Object.entries(dynamicImports).map(([name, loader]) => {
    const icon = loader.toString().match(/\/([A-Za-z0-9]+)\.mjs/)?.[1];
    assert.ok(icon, `Missing official Vue export for ${name}`);
    return [icon, `tabler:${name}`];
}));

const semantic = {};
const extraRegistry = read('resources/js/components/icons/extraRegistry.ts');
for (const mapping of [registry.match(/export const iconRegistry = \{([\s\S]*?)\n\}/)?.[1],
    extraRegistry.match(/export const extraIcons = \{([\s\S]*?)\n\}/)?.[1]]) {
    assert.ok(mapping, 'The UiIcon registries must declare their semantic keys');
    for (const line of mapping.trim().split('\n')) {
        const match = line.match(/^\s*'?([a-z0-9-]+)'?: (Icon\w+),\s*$/);
        assert.ok(match, `Unrecognized registry entry: ${line}`);
        const [, key, icon] = match;
        assert.ok(!Object.hasOwn(semantic, key), `Duplicate semantic key: ${key}`);
        assert.ok(exportToCode.has(icon), `Unknown native Vue export: ${icon}`);
        semantic[key] = exportToCode.get(icon);
    }
}

const publishedCategoryCodes = [...read('database/data/icons/reference-categories.php').matchAll(/'tabler:[a-z0-9-]+'/g)]
    .map(([code]) => code.slice(1, -1)).sort();
const categoryMapping = registry.match(/export const publicCategoryIcons = \{([\s\S]*?)\n\}/)?.[1];
assert.ok(categoryMapping, 'Expected a static registry for the default public categories');
const availableCategoryCodes = [...categoryMapping.matchAll(/'(tabler:[a-z0-9-]+)': (Icon\w+),/g)].map(([, code, icon]) => {
    assert.equal(exportToCode.get(icon), code, `Incorrect category export: ${code}`);
    return code;
}).sort();
assert.deepEqual(availableCategoryCodes, publishedCategoryCodes, 'Category defaults must render without catalog requests');

const assets = Object.entries(dynamicImports).map(([slug, loader]) => {
    const variant = slug.endsWith('-filled') ? 'filled' : 'outline';
    const name = variant === 'filled' ? slug.slice(0, -7) : slug;
    const source = metadata[name];
    assert.ok(source?.styles?.[variant], `Missing official ${variant} metadata for ${slug}`);
    const code = `tabler:${slug}`;
    const human = name.replaceAll('-', ' ');
    const label = human[0].toUpperCase() + human.slice(1);
    return {
        id: code,
        code,
        library: 'tabler',
        icon_name: loader.toString().match(/\/([A-Za-z0-9]+)\.mjs/)[1],
        variant,
        category: source.category.toLowerCase().replaceAll(' ', '-'),
        tags: [...new Set(source.tags)],
        label,
        description: source.tags.filter((tag) => tag !== name).join(', '),
        aliases: Object.keys(semantic).filter((key) => semantic[key] === code),
        is_active: true,
        sort_order: 0,
        library_version: version,
    };
}).sort((first, second) => first.code < second.code ? -1 : Number(first.code > second.code));
assets.forEach((entry, index) => { entry.sort_order = index + 1; });

const output = `{"version":${JSON.stringify(version)},"semantic":${JSON.stringify(semantic)},"icons":[\n${assets.map((icon) => JSON.stringify(icon)).join(',\n')}\n]}\n`;
const target = 'resources/js/components/icons/catalog.generated.json';
if (process.argv.includes('--check')) {
    assert.equal(read(target), output, 'The Tabler catalog is stale. Run npm run icons:generate.');
} else {
    writeFileSync(fromRoot(target), output);
}
console.log(`TABLER CATALOG VERIFIED ${assets.length} exports (${version})`);

const codes = Object.fromEntries([...Object.entries(semantic), ...assets.map(({ code }) => [code, code])]);
const index = `${JSON.stringify(codes)}\n`;
const indexPath = 'resources/js/components/icons/codes.generated.json';
if (process.argv.includes('--check')) {
    assert.equal(read(indexPath), index, 'The Tabler validation index is stale. Run npm run icons:generate.');
} else {
    writeFileSync(fromRoot(indexPath), index);
}
