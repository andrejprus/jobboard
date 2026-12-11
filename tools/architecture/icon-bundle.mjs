import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (file) => readFileSync(new URL(file, import.meta.url), 'utf8');
const registry = read('../../resources/js/components/icons/registry.ts');
const namedImports = (source) => source.match(/import\s*\{([^{}]+)\}\s*from '@tabler\/icons-vue'/)?.[1]
    .split(',').map((name) => name.trim()).filter(Boolean) ?? [];
const declared = namedImports(registry);
const auxiliary = namedImports(read('../../resources/js/components/icons/extraRegistry.ts'));
assert.ok(declared.length && auxiliary.length, 'Expected named Tabler imports in the icon registries');
const catalog = JSON.parse(read('../../resources/js/components/icons/catalog.generated.json'));
const manifest = JSON.parse(read('../../build-analysis/bundle/manifest.json'));
const graph = new Set();
const visit = (entry) => {
    if (graph.has(entry)) return;
    assert.ok(manifest[entry], `Build entry is missing: ${entry}`);
    graph.add(entry);
    (manifest[entry].imports ?? []).forEach(visit);
};
visit('resources/js/app.js');
visit('resources/js/components/layouts/PublicLayout.vue');
visit('resources/js/modules/public/pages/HomeView.vue');
const appFiles = new Set([...graph].map((key) => manifest[key].file));
assert.ok([...graph].every((key) => !/tabler-icon-(?:bucket|loader|catalog)|catalog\.generated\.json/.test(key)),
    'The application entry loads the full catalog or a catalog chunk');
const buckets = Object.values(manifest).filter(({ src }) => src?.includes('virtual:tabler-icon-bucket-'));
assert.equal(buckets.length, Math.ceil(catalog.icons.length / 96), 'Expected the complete catalog in bounded lazy chunks');
assert.ok(buckets.every(({ file }) => !appFiles.has(file)), 'A lazy catalog bucket also belongs to the initial bundle');

const report = read('../../build-analysis/stats.html').match(/^\s*const data = (.*);$/m);
assert.ok(report, 'Run npm run analyze:bundle to generate rendered module statistics');
const { nodeMetas, nodeParts } = JSON.parse(report[1]);
const rendered = Object.values(nodeMetas).filter(({ moduleParts }) => Object.values(moduleParts)
    .some((id) => nodeParts[id]?.renderedLength > 0));
const iconPath = /\/node_modules\/@tabler\/icons-vue\/dist\/esm\/icons\/[^/]+\.mjs$/;
const icons = rendered.filter(({ id }) => iconPath.test(id));
assert.equal(icons.length, catalog.icons.length, 'Build and official native Vue catalog differ');
const initial = icons.filter(({ moduleParts }) => Object.keys(moduleParts).some((file) => appFiles.has(file)));
const bucketFiles = new Set(buckets.map(({ file }) => file));
const common = icons.filter(({ moduleParts }) => Object.keys(moduleParts).some((file) => !bucketFiles.has(file)));
assert.ok(initial.length > 0 && initial.length <= declared.length, 'The public startup must use only its shared named icons');
assert.equal(common.length, new Set([...declared, ...auxiliary]).size, 'Every shared native icon should come from the named registry');
assert.ok(!rendered.some(({ id }) => /\/node_modules\/(?:lucide[^/]*\/|@heroicons\/|heroicons\/|@lucide\/vue\/)/.test(id)),
    'The build contains another icon library');
console.log(`${initial.length} at public startup and ${common.length} shared native icons, ${icons.length} total icons, ${buckets.length} lazy buckets`);
console.log('ICON BUNDLE VERIFIED');
