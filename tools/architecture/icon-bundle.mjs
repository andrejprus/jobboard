import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (file) => readFileSync(new URL(file, import.meta.url), 'utf8');
const registry = read('../../resources/js/components/icons/registry.ts');
const declared = registry.match(/import\s*\{([^{}]+)\}\s*from 'lucide-vue-next'/)?.[1].split(',').filter((name) => name.trim());
assert.ok(declared?.length, 'Expected named Lucide imports in the icon registry');

const report = read('../../build-analysis/stats.html').match(/^\s*const data = (.*);$/m);
assert.ok(report, 'Run npm run analyze:bundle to generate rendered module statistics');
const { nodeMetas, nodeParts } = JSON.parse(report[1]);
const rendered = Object.values(nodeMetas).filter(({ moduleParts }) => Object.values(moduleParts)
    .some((id) => nodeParts[id]?.renderedLength > 0));
const catalog = /\/node_modules\/lucide-vue-next\/dist\/esm\/icons\/[^/]+\.js$/;
const icons = rendered.filter(({ id }) => catalog.test(id));
assert.ok(icons.length > 0 && icons.length <= declared.length, 'The build includes icons beyond the registry or no Lucide icons');
assert.ok(!rendered.some(({ id }) => /\/node_modules\/(?:@heroicons\/|heroicons\/|@lucide\/vue\/)/.test(id)),
    'The build contains another icon library');
console.log(`${icons.length} rendered icon modules for ${declared.length} named imports`);
console.log('ICON BUNDLE VERIFIED');
