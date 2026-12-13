import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { join, relative, resolve, sep } from 'node:path';
import { parse } from 'vue/compiler-sfc';

const root = resolve(import.meta.dirname, '../..');
const source = (file) => readFileSync(file, 'utf8');
const tokenFile = join(root, 'resources/scss/_tokens.scss');
const spacingSteps = [...source(tokenFile).matchAll(/--ui-space-(\d+):/g)].map(([, step]) => step);
const spacingScale = new Set(['0', ...spacingSteps]);

function files(directory) {
    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const path = join(directory, entry.name);
        return entry.isDirectory() ? files(path) : [path];
    });
}

const rawColor = /#(?:[\da-f]{3}|[\da-f]{4}|[\da-f]{6}|[\da-f]{8})\b|\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\(/i;
const colorAttributes = /(?:^|\s)(?::|v-bind:)?(?:color|fill|stroke|stop-color|flood-color|lighting-color)\s*=\s*(["'])(.*?)\1/gs;
const headingSize = /<h[1-6]\b[^<>]*?\sclass\s*=\s*["'][^"'<>]*\btext-(?:xs|sm|base|lg|xl|[2-9]xl)\b/;
const colorUtilities = /\b(?:bg|text|border(?:-[ensbtlrxy])?|ring(?:-offset)?|outline|decoration|from|via|to|fill|stroke|shadow|divide|accent|placeholder)-(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|white|black|primary-\d+)(?:-\d+)?(?=[\s/'"`]|$)/;
const arbitraryUtility = /\b[a-z][\w-]*-\[[^\]\s]+\]|(?:^|[\s'"`])\[[a-z-]+:[^\]\s]+\]/;
const inlineStyle = /(?:\s|^)(?:v-bind:|:)?style(?:\.[a-z-]+)*\s*=/i;
const styleBinding = /(?:\{|,)\s*(?:style\b|["']style["']|\[\s*["']style["']\s*\])\s*(?=[:},])/;
const numericLayer = /\bz-index\s*:\s*-?\d+|\bz-\d+(?=[\s'"`]|$)/;
const spacingUtility = /(?<![\w-])-?(?:[mp][xysetblr]?|(?:gap|space)(?:-[xy])?)-(\d+(?:\.\d+)?|px)(?=[!\s'"`]|$)/g;
const decorativeUtility = /\b(?:rounded(?:-[setrbl]{1,2})?-(?:[3-9]|\d{2,})xl|shadow-(?:md|lg|xl|\d+xl)|drop-shadow(?:-[\w-]+)?|backdrop-(?:blur|contrast|saturate|brightness)(?:-[\w-]+)?|bg-(?:gradient|linear|conic|radial)(?:-[\w-]+)?)(?=[!\s'"`]|$)/;
const decorativeStyle = /\b(?:backdrop-filter\s*:|(?:repeating-)?(?:linear|radial|conic)-gradient\(|drop-shadow\()/;
const tailwindDirective = /@(?:theme|apply|tailwind|source|plugin|variant|utility|custom-variant|reference|config)\b|@import\s+["']tailwindcss\b/;
const literalLength = /[{;]\s*[\w-]+:[^{};]*?(?<![\w.])(?:[1-9]\d*(?:\.\d+)?|\d*\.\d*[1-9]\d*)(?:px|rem)\b/;
const nativeControl = /^(?:button|input|select|textarea)$/;
const nativeField = /^(?:input|select|textarea)$/;

function isApplicationField(node) {
    return nativeField.test(node.tag) && !node.props?.some((prop) => prop.name === 'type' && prop.value?.content === 'hidden');
}

function visualRulesOfElement(node) {
    const properties = node.props ?? [];
    const classes = new Set((properties.find((prop) => prop.name === 'class')?.value?.content ?? '').split(/\s+/));
    const binding = properties.find((prop) => prop.name === 'bind' && !prop.arg && styleBinding.test(prop.exp?.content ?? ''));
    const type = properties.find((prop) => prop.name === 'type')?.value?.content;
    const rounded = [...classes].some((name) => /^rounded(?:-\w+)?$/.test(name));
    const rules = [];
    if (binding) rules.push('inline style in v-bind');
    if (nativeControl.test(node.tag) && !['checkbox', 'radio', 'file'].includes(type)
        && rounded && ['border-control', 'bg-primary', 'bg-action-hover'].some((name) => classes.has(name))) {
        rules.push('native control with a custom appearance; use a shared component or control class');
    }
    if (['rounded-xl', 'border', 'border-subtle', 'bg-surface'].every((name) => classes.has(name))) {
        rules.push('repeated surface appearance; use UiCard or ui-surface');
    }
    return rules;
}

function* elements(node) {
    if (node.tag) yield node;
    for (const child of node.children ?? []) {
        if (typeof child === 'object') yield* elements(child);
    }
}

assert(colorUtilities.test('hover:text-gray-700') && !colorUtilities.test('hover:text-secondary'));
assert(inlineStyle.test('<div v-bind:style="props">') && inlineStyle.test('<div style="width: 3px">'));
assert(inlineStyle.test('<div v-bind:style.camel="props">'));
assert(styleBinding.test("{ ...attrs, ['style']: sizes }") && styleBinding.test('{ style }'));
assert(!styleBinding.test("{ title: 'set style', ...attrs }"));
assert(arbitraryUtility.test('lg:grid-cols-[1fr_auto]') && !arbitraryUtility.test('lg:layout-main-side'));
assert(arbitraryUtility.test(' [color:red]') && !arbitraryUtility.test(' [value: string]'));
assert(rawColor.test('#123456') && !rawColor.test('var(--ui-color-focus)'));
assert([...'<path :fill="\'#2563eb\'" />'.matchAll(colorAttributes)].some((match) => rawColor.test(match[2])));
assert(![...'<a href="#abc">Link</a>'.matchAll(colorAttributes)].length);
assert(headingSize.test('<h1 class="text-3xl font-semibold">') && !headingSize.test('<h1 class="text-page-title">'));
assert(numericLayer.test('z-index: 20') && !numericLayer.test('z-index: var(--ui-layer-menu)'));
assert(tailwindDirective.test('@reference "tailwindcss";') && !tailwindDirective.test('@use "abstracts/functions";'));
assert(literalLength.test('.panel { min-width: calc(100vw - 12rem); }'));
assert(literalLength.test('.panel { margin: 0 .25rem; }'));
assert(!literalLength.test('@container panel (width >= 28rem) { .panel { width: var(--ui-panel-width, 0px); } }'));
assert.deepEqual([...'"sm:px-3.5 -mt-2 scroll-mt-24 gap-12"'.matchAll(spacingUtility)].map((match) => match[1]), ['3.5', '2', '12']);
assert(decorativeUtility.test('hover:shadow-xl rounded-md') && !decorativeUtility.test('shadow-ui-overlay rounded-2xl'));
assert(decorativeStyle.test('background: linear-gradient(to right, currentColor, transparent)'));
const sassSteps = source(join(root, 'resources/scss/abstracts/_variables.scss')).match(/\$spacing-steps:\s*([^;]+);/)?.[1];
assert.deepEqual(sassSteps?.split(/\s*,\s*/), spacingSteps, 'Sass spacing variants must use the CSS token scale');

const example = parse(`<template>
    <button class="rounded-md border-control" />
    <input class="form-control mt-1" />
    <input type="checkbox" class="rounded border-control" />
    <div class="p-4 border rounded-xl bg-surface border-subtle" />
    <div v-bind="{ ...attrs, style }" />
</template>`).descriptor.template.ast;
assert.deepEqual([...elements(example)].map((node) => visualRulesOfElement(node).length), [1, 0, 0, 1, 1]);
assert.deepEqual([...elements(example)].map(isApplicationField), [false, true, true, false, false]);
assert(!isApplicationField({ tag: 'input', props: [{ name: 'type', value: { content: 'hidden' } }] }));

const problems = [];
function check(file, text, rules) {
    for (const [rule, pattern] of rules) {
        const match = pattern.exec(text);
        if (match) problems.push(`${relative(root, file)}: ${rule} (${match[0].trim()})`);
    }
}

const androidStyle = source(join(root, 'android/app/src/main/res/values/styles.xml'));
assert.match(androidStyle, /name="AppTheme" parent="android:style\/Theme\.Material\.Light\.NoActionBar"/u);
for (const document of ['app', 'components/layouts/recovery', 'components/documents/layout', 'components/mail-message']) {
    assert.match(source(join(root, 'resources/views', document + '.vue')), /name="color-scheme" content="only light"/u);
}
const alternateScheme = /prefers-color-scheme\s*:\s*dark|(?:data-theme|dataset\.theme)\s*=\s*['"]dark['"]|color-scheme\s*:\s*[^;{}]*\bdark\b|(?:^|[\s"'])dark:[\w-]/iu;
assert(alternateScheme.test('@media (prefers-color-scheme: dark)'));
assert(!alternateScheme.test('@media (forced-colors: active)'));
for (const file of files(join(root, 'resources'))) {
    if (/\.(?:vue|scss|[jt]s)$/u.test(file) && !file.includes('/tests/') && alternateScheme.test(source(file))) {
        problems.push(relative(root, file) + ': use the light palette only');
    }
    if (/\.(?:css|sass)$/i.test(file)) problems.push(relative(root, file) + ': use SCSS for style sources');
}

for (const directory of ['resources/js', 'resources/views']) {
    for (const file of files(join(root, directory))) {
        if (!/\.(?:vue|[jt]s|blade\.php)$/.test(file) || /[/\\](?:tests|localization)[/\\]/.test(file)) continue;
        const contents = source(file);
        check(file, contents, [
            ['inline style', inlineStyle],
            ['palette utility', colorUtilities],
            ['arbitrary utility', arbitraryUtility],
            ['numeric layer', numericLayer],
            ['decorative utility', decorativeUtility],
        ]);
        for (const [utility, step] of contents.matchAll(spacingUtility)) {
            if (!spacingScale.has(step)) problems.push(`${relative(root, file)}: spacing outside the token scale (${utility})`);
        }
        if (file.endsWith('.vue')) {
            const { script, scriptSetup, styles, template } = parse(contents).descriptor;
            check(file, template?.content ?? '', [['non-semantic heading size', headingSize]]);
            if (styles.length) problems.push(`${relative(root, file)}: place component styles in the shared SCSS modules`);
            if (template?.ast) {
                for (const node of elements(template.ast)) {
                    if (file.startsWith(join(root, 'resources/js/modules') + sep) && isApplicationField(node)) {
                        problems.push(`${relative(root, file)}:${node.loc.start.line}: use a shared Form component for the application field`);
                    }
                    for (const rule of visualRulesOfElement(node)) {
                        problems.push(`${relative(root, file)}:${node.loc.start.line}: ${rule}`);
                    }
                }
            }
            for (const block of [script, scriptSetup].filter(Boolean)) {
                check(file, block.content, [['raw color', rawColor]]);
            }
            for (const [, , value] of (template?.content ?? '').matchAll(colorAttributes)) {
                check(file, value, [['raw color attribute', rawColor]]);
            }
        }
    }
}

const printTokens = join(root, 'resources/scss/documents/_tokens.scss');
const paletteDirectory = join(root, 'resources/scss/themes');
const paletteFiles = readdirSync(paletteDirectory).filter((file) => file.endsWith('.scss'));
assert(paletteFiles.includes('_light.scss'));
const cssEntry = source(join(root, 'resources/scss/app.scss'));
const tailwindSources = new Set(['_tailwind.scss', '_theme.scss', 'layouts/_public.scss']
    .map((file) => join(root, 'resources/scss', file)));
for (const file of files(join(root, 'resources/scss'))) {
    assert(file.endsWith('.scss'), `Expected a SCSS source: ${file}`);
    const contents = source(file);
    if (file === printTokens && /[{}]/.test(contents)) problems.push('Use only Sass variables for document tokens');
    if (file !== printTokens && !paletteFiles.some((palette) => file === join(paletteDirectory, palette))) {
        check(file, contents, [['raw color', rawColor], ['numeric layer', numericLayer], ['decorative effect', decorativeStyle]]);
    }
    if (!tailwindSources.has(file)) check(file, contents, [['Tailwind directive outside its integration modules', tailwindDirective]]);
    if (file !== printTokens && file !== tokenFile && file !== join(root, 'resources/scss/_theme.scss')) {
        check(file, contents, [['length outside the token files', literalLength]]);
    }
}

function colorTokens(css, name) {
    const entries = [...css.matchAll(/--ui-color-([\w-]+):\s*([^;]+);/g)]
        .map(([, role, value]) => [role, value.trim()]);
    const tokens = new Map(entries);
    assert.equal(tokens.size, entries.length, `${name} defines a color role more than once`);
    return tokens;
}

function assertPaletteRoles(palette, colors, required, defaults) {
    for (const role of required.keys()) {
        assert(colors.has(role), `${palette} must define --ui-color-${role}`);
    }
    for (const role of colors.keys()) {
        assert(required.has(role) || defaults.has(role), `${palette} defines an unknown color role --ui-color-${role}`);
    }
}
function linearColor(tokens, name, visited = new Set()) {
    assert(!visited.has(name), `Circular color alias ${name}`);
    const value = tokens.get(name);
    assert(value, `Missing color token ${name}`);
    const alias = value.match(/^var\(--ui-color-([\w-]+)\)$/);
    if (alias) return linearColor(tokens, alias[1], visited.add(name));
    assert.match(value, /^#[\da-f]{6}$/i);
    return (value.slice(1).match(/../g)).map((component) => {
        const channel = parseInt(component, 16) / 255;
        return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
    });
}
function luminance(tokens, name) {
    const [red, green, blue] = linearColor(tokens, name);
    return red * 0.2126 + green * 0.7152 + blue * 0.0722;
}
const ordinarySurfaces = ['canvas', 'surface', 'surface-muted'];
const tones = ['success', 'warning', 'danger', 'info'];
const tintedSurfaces = tones.map((tone) => tone + '-bg');
const on = (foregrounds, backgrounds, minimum) => foregrounds.flatMap((foreground) =>
    backgrounds.map((background) => [foreground, background, minimum]));
const pairs = [
    ...on(['text', 'text-secondary', 'text-muted', 'info'], [...ordinarySurfaces, ...tintedSurfaces], 4.5),
    ...on(['primary', 'primary-active', 'success', 'warning', 'danger'], ordinarySurfaces, 4.5),
    ...on(['primary-active'], tintedSurfaces, 4.5),
    ...on(['on-primary'], ['primary', 'primary-hover', 'primary-active'], 4.5),
    ...on(['on-danger'], ['danger', 'danger-hover'], 4.5),
    ['text', 'hover', 4.5],
    ['disabled', 'disabled-bg', 4.5],
    ...tones.map((tone) => [tone, tone + '-bg', 4.5]),
    ['selected', 'selected-bg', 4.5],
    ...on(['input-border', 'focus', 'danger'], [...ordinarySurfaces, ...tintedSurfaces], 3),
    ...on(['primary', 'primary-hover', 'primary-active', 'danger-hover'], [...ordinarySurfaces, ...tintedSurfaces], 3),
    ['input-border', 'hover', 3],
    ['focus', 'selected-bg', 3],
    ['selected', 'surface', 3],
    ...on(tones, ['surface-muted'], 3),
];

const defaults = colorTokens(source(tokenFile), 'tokens.scss');
const light = source(join(paletteDirectory, '_light.scss'));
const required = colorTokens(light, '_light.scss');
assert.match(light, /:where\(:root\)\s*,\s*\[data-theme=['"]light['"]\]/);
const references = new Set(
    ['resources/pwa', 'resources/scss']
        .flatMap((directory) => files(join(root, directory)))
        .filter((file) => /\.s?css$/.test(file))
        .flatMap((file) => [...source(file).matchAll(/var\(--ui-color-([\w-]+)/g)].map(([, role]) => role)),
);
for (const role of references) {
    assert(required.has(role) || defaults.has(role), `Undefined color role --ui-color-${role}`);
}
assert.throws(() => assertPaletteRoles('fixture.css', new Map(), required, defaults), /must define --ui-color-/);
assert.throws(() => colorTokens('--ui-color-text: #ffffff; --ui-color-text: #000000;', 'fixture.css'), /more than once/);

assert.deepEqual(paletteFiles, ['_light.scss'], 'Only the light palette is supported');
for (const palette of paletteFiles) {
    const theme = palette.slice(1, -5);
    assert(cssEntry.includes(`'themes/${theme}'`), `Palette ${palette} is missing from the SCSS entry`);
    const css = source(join(paletteDirectory, palette));
    assert.match(theme, /^[a-z][a-z0-9-]*$/);
    assert.match(css, new RegExp(`\\[data-theme=['"]${theme}['"]\\]\\s*\\{`));
    assert.match(css, /\bcolor-scheme:\s*only light\s*;/);
    const colors = colorTokens(css, palette);
    assertPaletteRoles(palette, colors, required, defaults);
    const tokens = new Map([...defaults, ...colors]);
    for (const [foreground, background, minimum] of pairs) {
        const [front, back] = [luminance(tokens, foreground), luminance(tokens, background)];
        const contrast = (Math.max(front, back) + 0.05) / (Math.min(front, back) + 0.05);
        const result = `${palette} ${foreground} on ${background}: ${contrast.toFixed(3)} (min ${minimum})`;
        if (contrast < minimum) problems.push(result);
        if (process.argv.includes('--contrast-report')) console.log(result);
    }
}

assert.equal(problems.length, 0, problems.join('\n'));
console.log(`${pairs.length * paletteFiles.length} contrast checks · DESIGN SYSTEM VERIFIED`);
