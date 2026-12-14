import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
const { icons, ...exports } = await import('@lucide/vue');

const root = new URL('../../', import.meta.url);
const path = (file) => fileURLToPath(new URL(file, root));
const read = (file) => readFileSync(path(file), 'utf8');
const json = (file) => JSON.parse(read(file));
const data = (file) => json('database/data/icons/' + file + '.json');
const checking = process.argv.includes('--check');
function emit(file, text) {
    if (checking) {
        assert.ok(read(file) === text, `Stale file ${file}. Run npm run icons:generate.`);
    } else writeFileSync(path(file), text);
}

const pkg = 'node_modules/@lucide/vue/';
const { version, module: entry } = json(pkg + 'package.json');
const distribution = pkg + entry.substring(0, entry.lastIndexOf('/') + 1);
const { version: datasetVersion, source, license, ...metadata } = data('lucide-metadata');
assert.equal(version, datasetVersion, 'Refresh the metadata for this exact release.');
assert.equal(license, read(pkg + 'LICENSE'));
assert.equal(source, 'lucide-static/tags.json');
const fileNames = [...read(distribution + 'icons/index.mjs').matchAll(/export \{ default as (\w+) \} from '\.\/([a-z0-9-]+)\.mjs'/g)];
assert.equal(fileNames.length, Object.keys(icons).length);
assert.deepEqual(new Set(Object.keys(metadata)), new Set(fileNames.map(([, , slug]) => slug)));
const slugs = new Map();
const native = new Map();
const ownAliases = new Map();
const codeFor = (name) => {
    const slug = Object.hasOwn(exports, name) ? slugs.get(exports[name]) : null;
    assert.ok(slug, `Unknown Vue export: ${name}`);
    return 'lucide:' + slug;
};
for (const [, name, slug] of fileNames) {
    assert.equal(typeof icons[name], 'function', name);
    assert.equal(exports[name], icons[name]);
    const { __iconData: definition } = await import(new URL(`${distribution}icons/${slug}.mjs`, root).href);
    assert.equal(definition.name, slug);
    assert.ok(definition.node.length);
    native.set(slug, { name, ...definition, exportName: name });
    slugs.set(icons[name], slug);
    for (const alias of definition.aliases ?? []) {
        assert.match(alias, /^[a-z0-9]+(?:-[a-z0-9]+)*$/);
        ownAliases.set('lucide:' + alias, 'lucide:' + slug);
    }
}
assert.equal(slugs.size, native.size);

const defaultLabels = data('locales/en');
const supported = json('database/data/system/locales.json').locales;
for (const locale of Object.keys(supported)) {
    assert.match(locale, /^[a-z]{2}(?:-[a-zA-Z]+)?$/);
    const raw = read('database/data/icons/locales/' + locale + '.json');
    const labels = JSON.parse(raw);
    assert.deepEqual(new Set(Object.keys(labels)), new Set(native.keys()), 'Check icon keys for ' + locale);
    assert.equal(raw.match(/^\s*"[a-z0-9-]+"\s*:/gm)?.length, native.size, 'Repeated icon keys in ' + locale);
    for (const [slug, name] of Object.entries(labels)) {
        assert.ok(typeof name === 'string' && name.trim() === name && name.length > 0 && name.length <= 100
            && !/[<>\r\n]|(?:lucide|tabler):/iu.test(name), 'Invalid localized name: ' + locale + '.' + slug);
    }
}

function registry(file, section) {
    const ts = read(`resources/js/components/icons/${file}.ts`);
    const body = ts.split(`export const ${section} = {\n`)[1]?.split('\n}')[0];
    assert.ok(body, `No entries for ${section}`);
    const names = new Map();
    for (const row of body.split('\n')) {
        const match = row.match(/^\s*'?([a-z0-9:-]+)'?: (\w+),$/);
        assert.ok(match, `Unrecognized icon entry: ${row}`);
        const [, key, name] = match;
        assert.ok(!names.has(key), `Duplicate icon entry: ${key}`);
        names.set(key, codeFor(name));
    }
    return names;
}
const semantic = registry('registry', 'iconRegistry');
for (const [key, code] of registry('extraRegistry', 'extraIcons')) {
    assert.ok(!semantic.has(key), `Duplicate semantic code: ${key}`);
    semantic.set(key, code);
}
const immediate = registry('registry', 'immediateIcons');
const filled = registry('registry', 'fillableIcons');
for (const [key, code] of filled) assert.equal(code, 'lucide:' + key);
const directions = data('directions');
assert.equal(Object.keys(directions).length, 65);
const categories = { ...data('additional-categories'), ...directions };
const categoryCodes = Object.entries(categories).sort().map(([key, name]) => {
    assert.match(key, /^[a-z][a-z0-9_-]+$/);
    const code = codeFor(name);
    assert.equal(immediate.get(code), code, `Default category must render immediately: ${key}`);
    return [key, code];
});
const keys = new Set(categoryCodes.map(([key]) => key));
for (const { key } of json('database/data/occupations/lpk/catalog.json').categories) assert.ok(keys.has(key), key);
const historic = data('legacy-aliases');
const compatibility = new Map();
for (const [slug, names] of Object.entries(historic)) {
    assert.ok(native.has(slug) || (slug.endsWith('-filled') && filled.has(slug.slice(0, -7))), slug);
    for (const name of names) {
        assert.match(name, /^[a-z0-9]+(?:-[a-z0-9]+)*$/);
        const key = 'tabler:' + name;
        assert.ok(!compatibility.has(key), `Duplicate historical alias: ${key}`);
        compatibility.set(key, 'lucide:' + slug);
    }
}
assert.equal(compatibility.size, 6934, 'All previous public codes must resolve');
const identifiers = new Map([...semantic, ...ownAliases, ...compatibility]);
const names = new Map();
for (const [key, code] of identifiers) {
    if (!names.has(code)) names.set(code, []);
    names.get(code).push(key);
}
const records = [];
const compare = (a, b) => a < b ? -1 : Number(a > b);
const directionTags = new Map();
for (const [key, code] of categoryCodes) {
    if (!directionTags.has(code)) directionTags.set(code, []);
    directionTags.get(code).push(key);
}
for (const [slug, { exportName }] of native) {
    const baseCode = 'lucide:' + slug;
    const [category, ...tags] = metadata[slug];
    assert.match(category, /^[a-z0-9-]+$/);
    const label = defaultLabels[slug];
    for (const variant of filled.has(slug) ? ['outline', 'filled'] : ['outline']) {
        const code = baseCode + (variant === 'filled' ? '-filled' : '');
        assert.ok(!identifiers.has(code), `Duplicate Lucide code: ${code}`);
        identifiers.set(code, code);
        const aliases = (names.get(code) ?? []).sort(compare);
        const terms = [...new Set([slug, ...tags, ...(directionTags.get(baseCode) ?? [])])];
        records.push({
            id: code, code, library: 'lucide', icon_name: exportName, variant, category, tags: terms, label,
            description: label + ' (' + variant + ', ' + category + ')', aliases, is_active: true, sort_order: 0, library_version: version,
            label_key: 'icon_names.' + slug, description_key: 'icons.picker.description',
        });
    }
}
records.sort((a, b) => compare(a.code, b.code));
records.forEach((row, i) => { row.sort_order = i + 1; });
for (const [key, code] of immediate) assert.equal(identifiers.get(key), code, `Immediate icon mismatch: ${key}`);
for (const [key, code] of identifiers) {
    assert.equal(identifiers.get(code), code, `Unresolved alias: ${key}`);
    assert.ok(key.length <= 100);
}

const manifest = { version, semantic: Object.fromEntries(semantic), directions: Object.fromEntries(categoryCodes.filter(([key]) => Object.hasOwn(directions, key))) };
emit('resources/js/components/icons/catalog.generated.json',
    JSON.stringify(manifest).slice(0, -1) + ',"icons":[\n' + records.map(row => JSON.stringify(row)).join(',\n') + '\n]}\n');
emit('resources/js/components/icons/codes.generated.json', JSON.stringify(Object.fromEntries(identifiers)) + '\n');
emit('database/data/icons/reference-categories.php',
    "<?php\n\n// Generated by npm run icons:generate.\nreturn [\n" + categoryCodes.map(([key, code]) => `    '${key}' => '${code}',`).join('\n') + '\n];\n');

// These actions must still work when JavaScript is unavailable. No runtime SVG strings or HTML input.
const historyIcons = new Set(['changelog.lt.json', 'changelog.mobile.lt.json']
    .flatMap(file => json('resources/js/modules/public/content/' + file))
    .flatMap(day => Object.values(day.sections).flat().map(entry => entry.icon)));
// The first HTML needs the same glyphs as the Vue menus, even if a changelog entry is removed.
const breadcrumbIcons = [
    ...Object.values(json('database/data/navigation/public.json').links).map(link => link.icon),
    'admin', 'candidate', 'jobs', 'companies', 'email', 'help', 'messages', 'location', 'map', 'settings',
    'smartphone', 'website', 'document', 'verification', 'notifications', 'team', 'layout', 'audit', 'database',
    'filters', 'favorites', 'interview', 'resume', 'palette', 'edit', 'documents', 'photo', 'error', 'warning',
    'offer', 'candidate-search', 'add', 'ats', 'portfolio', 'draft', 'tasks', 'comparison', 'analytics', 'monitoring',
    'backup', 'photo-album', 'statistics', 'security', 'advanced-search', 'report-analytics', 'password', 'key',
    'lucide:chart-bar', 'lucide:laptop', 'lucide:network', 'lucide:accessibility', 'lucide:globe',
    'lucide:shield-exclamation-point', 'lucide:shield-alert', 'lucide:building-2', 'lucide:clipboard-list',
    'lucide:monitor-check', 'lucide:chart-no-axes-combined', 'lucide:database-backup', 'lucide:columns-3', 'lucide:kanban',
];
const viewIcons = {
    ...Object.fromEntries([...new Set([...historyIcons, ...breadcrumbIcons])].sort().map(key => {
        const slug = identifiers.get(key)?.slice(7).replace(/-filled$/u, '');
        assert(native.has(slug), 'Unknown server-rendered icon ' + key);
        return [key, native.get(slug).exportName];
    })),
    ...Object.fromEntries(categoryCodes.map(([key, code]) => [code, categories[key]])),
    flag: 'Flag', headset: 'Headset',
    privacy: 'ShieldLock', document: 'FileText', cookies: 'Settings', accessibility: 'Accessibility',
    info: 'Info', register: 'UserRoundPlus', menu: 'Menu', 'arrow-right': 'ArrowRight', profile: 'UserRound', confirm: 'Check', candidates: 'UsersRound',
    languages: 'Languages', home: 'House', history: 'History', lock: 'LockKeyhole', refresh: 'RefreshCw', login: 'LogIn', briefcase: 'BriefcaseBusiness', 'help-circle': 'CircleQuestionMark',
    send: 'Send', search: 'Search', calendar: 'Calendar', building: 'Building2', category: 'LayoutGrid',
    'map-pin': 'MapPin', download: 'Download', 'external-link': 'ExternalLink', mail: 'Mail',
    'chevron-left': 'ChevronLeft', 'chevron-right': 'ChevronRight', 'chevron-up': 'ChevronUp',
};
const cases = Object.entries(viewIcons).map(([name, icon]) => {
    const { node } = native.get(codeFor(icon).slice(7));
    const elements = node.map(([tag, properties]) => {
        assert.match(tag, /^(path|line|polyline|polygon|circle|rect|ellipse)$/);
        const attributes = Object.entries(properties).filter(([attr]) => attr !== 'key').map(([attr, value]) => {
            assert.match(attr, /^[a-z0-9-]+$/);
            assert.match(String(value), /^[a-zA-Z0-9., +\-]+$/);
            return `${attr}="${value}"`;
        }).join(' ');
        return `            <${tag} ${attributes} />`;
    });
    return `    <template v-if="name === '${name}'">\n${elements.join('\n')}\n    </template>`;
});
emit('resources/views/components/lucide-icon.vue', `<!-- Generated by npm run icons:generate from @lucide/vue. -->
<script setup>
defineProps(['name', 'size']);
</script>

<template>
  <svg xmlns="http://www.w3.org/2000/svg" :width="size ?? 20" :height="size ?? 20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="lucide" v-bind="$attrs">
${cases.map((entry,i) => i ? entry.replace('v-if=', 'v-else-if=') : entry).join('\n')}
  </svg>
</template>
`);
console.log(`LUCIDE CATALOG VERIFIED ${native.size} components, ${records.length} variants, ${compatibility.size} historical codes, ${categoryCodes.length} categories (${version})`);
