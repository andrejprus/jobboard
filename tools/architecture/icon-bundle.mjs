import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import * as lucide from '@lucide/vue';
import { bucketSize } from '../icons/vite-plugin.mjs';

const read = (file) => readFileSync(new URL(file, import.meta.url), 'utf8');
const namedImports = (source) => source.match(/import\s*\{([^{}]+)\}\s*from '@lucide\/vue'/)?.[1]
    .split(',').map((name) => name.trim()).filter(Boolean) ?? [];
const declared = namedImports(read('../../resources/js/components/icons/registry.ts'));
const auxiliary = namedImports(read('../../resources/js/components/icons/extraRegistry.ts'));
assert.ok(declared.length && auxiliary.length, 'Expected named Lucide imports in both icon registries');
const catalog = JSON.parse(read('../../resources/js/components/icons/catalog.generated.json'));
const glyphs = catalog.icons.filter(({ variant }) => variant === 'outline');
const code = new Map(glyphs.map(({ icon_name, code }) => [lucide[icon_name], code.slice(7)]));
assert.equal(code.size, Object.keys(lucide.icons).length);
const slugs = (imports) => new Set(imports.map(name => code.get(lucide[name])));
const manifest = JSON.parse(read('../../build-analysis/bundle/manifest.json'));
const graph = new Set();
const visit = (entry) => {
    if (graph.has(entry)) return;
    assert.ok(manifest[entry], 'Build entry is missing: ' + entry);
    graph.add(entry);
    (manifest[entry].imports ?? []).forEach(visit);
};
visit('resources/js/app.js');
visit('resources/js/components/layouts/PublicLayout.vue');
visit('resources/js/modules/public/pages/HomeView.vue');
const appFiles = new Set([...graph].map((key) => manifest[key].file));
assert.ok([...graph].every((key) => !/lucide-icon-(?:bucket|loader|catalog|aliases)|(?:catalog|codes)\.generated\.json/.test(key)),
    'The application entry loads the full catalog or a catalog chunk');
const lazy = (prefix) => Object.values(manifest).filter(({ src }) => src?.startsWith('virtual:lucide-icon-' + prefix));
const buckets = lazy('bucket-');
assert.equal(buckets.length, Math.ceil(glyphs.length / bucketSize), 'Expected the complete catalog in bounded lazy chunks');
for (const name of ['loader', 'catalog', 'aliases']) assert.equal(lazy(name).length, 1, 'Expected one lazy ' + name);
assert.ok(lazy('').every(({ file, isDynamicEntry }) => isDynamicEntry && !appFiles.has(file)), 'A lazy catalog chunk belongs to the initial bundle');

const report = read('../../build-analysis/stats.html').match(/^\s*const data = (.*);$/m);
assert.ok(report, 'Run npm run analyze:bundle to generate rendered module statistics');
const { nodeMetas, nodeParts } = JSON.parse(report[1]);
const rendered = Object.values(nodeMetas).filter(({ moduleParts }) => Object.values(moduleParts)
    .some((id) => nodeParts[id]?.renderedLength > 0));
const iconPath = /\/node_modules\/@lucide\/vue\/dist\/esm\/icons\/([^/]+)\.mjs$/;
const icons = rendered.filter(({ id }) => iconPath.test(id));
const built = (list) => new Set(list.map(({ id }) => id.match(iconPath)[1]));
assert.equal(icons.length, code.size, 'Build and official native Vue catalog differ');
assert.deepEqual(built(icons), new Set(code.values()));
const initial = icons.filter(({ moduleParts }) => Object.keys(moduleParts).some((file) => appFiles.has(file)));
const bucketFiles = new Set(buckets.map(({ file }) => file));
const common = icons.filter(({ moduleParts }) => Object.keys(moduleParts).some((file) => !bucketFiles.has(file)));
for (const file of bucketFiles) {
    const count = icons.filter(({ moduleParts }) => Object.hasOwn(moduleParts, file)).length;
    assert.ok(count <= bucketSize, 'Oversized icon chunk ' + file);
}
assert.deepEqual(built(initial), slugs(declared), 'Startup must only load the public named icons');
assert.deepEqual(built(common), slugs([...declared, ...auxiliary]), 'Only named Lucide icons may be shared outside of buckets');
assert.ok(!rendered.some(({ id }) => /\/node_modules\/(?:lucide[^/]*\/|@heroicons\/|heroicons\/|@tabler\/)/.test(id)),
    'The build contains another icon library');
console.log(initial.length + ' public startup icons, ' + common.length + ' shared native icons, ' + icons.length
    + ' total icons, ' + buckets.length + ' lazy buckets');
console.log('ICON BUNDLE VERIFIED');
