import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from 'vue/compiler-sfc';

const root = fileURLToPath(new URL('../../', import.meta.url));
const semanticPurposes = new Set(['text', 'record', 'reference']);
const bladePurposes = new Set([...semanticPurposes, 'breadcrumb', 'brand']);
const rawVueLinks = new Set(['a', 'RouterLink', 'router-link']);
const routerPrimitive = 'resources/js/components/navigation/NavigationLink.vue';
const bladePrimitives = new Set([
    'resources/views/components/action.blade.php',
    'resources/views/components/content-link.blade.php',
]);
const sourceDirectories = ['resources/js', 'resources/views'];
const frontendIconsPath = 'resources/js/components/icons/codes.generated.json';
const bladeIconsPath = 'resources/views/components/tabler-icon.blade.php';
const staged = process.argv.includes('--staged');
const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8' });
const readSource = (file) => staged ? git('show', `:${file}`) : readFileSync(join(root, file), 'utf8');
const frontendIcons = JSON.parse(readSource(frontendIconsPath));
const bladeIcons = new Set([...readSource(bladeIconsPath).matchAll(/@case\(['"]([^'"]+)['"]\)/gu)].map(([, name]) => name));

function attribute(node, name) {
    return node.props?.find(prop => prop.name === name || (prop.name === 'bind' && prop.arg?.content === name));
}

function isActionSlot(node) {
    return node.tag === 'template' && node.props.some(prop => prop.name === 'slot' && ['action', 'actions'].includes(prop.arg?.content));
}

function includesIcon(node) {
    return ['UiIcon', 'FileIcon'].includes(node.tag)
        || (node.children ?? []).some(child => typeof child === 'object' && includesIcon(child));
}

function inspectVue(text, file) {
    const errors = [];
    const template = parse(text, { filename: file }).descriptor.template;
    function inspect(node, actionSlot) {
        const { tag } = node;
        const report = (message) => errors.push(`${file}:${node.loc.start.line} <${tag}> ${message}`);
        if (rawVueLinks.has(tag) && file !== routerPrimitive) {
            report('переход оформляйте через UiButton с иконкой, смысловую ссылку через UiLink');
        }
        if (tag === 'UiLink') {
            if (actionSlot || attribute(node, 'role')?.value?.content === 'button') {
                report('используйте UiButton с иконкой, сохраняя href или to');
            } else if (!semanticPurposes.has(attribute(node, 'purpose')?.value?.content)) {
                report('задайте purpose со значением text, record или reference');
            }
        }
        if (tag === 'NavigationLink' && !attribute(node, 'icon') && !includesIcon(node)) report('укажите иконку пункта навигации');
        if (['UiButton', 'UiIconButton'].includes(tag) && (attribute(node, 'to') || attribute(node, 'href'))) {
            const icon = attribute(node, 'icon');
            if (!icon && !includesIcon(node)) report('укажите тематическую иконку перехода');
            if (icon?.value && !Object.hasOwn(frontendIcons, icon.value.content)) report('выберите иконку из локального каталога');
        }
        for (const child of node.children ?? []) {
            if (typeof child === 'object') inspect(child, actionSlot || isActionSlot(node));
        }
    }
    if (template?.ast) inspect(template.ast, false);
    return errors;
}

function inspectBlade(text, file) {
    const errors = [];
    const source = text.replace(/\{\{--[\s\S]*?--\}\}|<!--[\s\S]*?-->/gu, (comment) => comment.replace(/[^\n]/gu, ' '));
    for (const match of source.matchAll(/<(a|x-action|x-content-link)(?=\s|>)(?:[^>"']|"[^"]*"|'[^']*')*>/gu)) {
        const [markup, tag] = match;
        const report = (message) => errors.push(`${file}:${source.slice(0, match.index).split('\n').length} <${tag}> ${message}`);
        if (tag === 'a' && !bladePrimitives.has(file)) report('используйте x-action с иконкой или x-content-link');
        if (tag === 'x-action') {
            if (!/\s:?icon\s*=/u.test(markup)) report('укажите иконку действия');
            const icon = markup.match(/\sicon\s*=\s*(['"])([\w-]+)\1/u)?.[2];
            if (icon && !bladeIcons.has(icon)) report('выберите иконку из локального каталога Blade');
        }
        if (tag === 'x-content-link') {
            const purpose = markup.match(/\spurpose\s*=\s*(["'])([a-z]+)\1/u)?.[2];
            if (!bladePurposes.has(purpose)) report('укажите назначение смысловой ссылки');
        }
    }
    return errors;
}

function workingFiles() {
    return sourceDirectories.flatMap(directory => readdirSync(join(root, directory), { recursive: true, withFileTypes: true })
        .filter(entry => entry.isFile())
        .map(entry => relative(root, join(entry.parentPath, entry.name))));
}

assert.equal(inspectVue('<template><RouterLink to="/jobs" /></template>', 'demo.vue').length, 1);
assert.equal(inspectVue('<template><UiLink to="/jobs" /></template>', 'demo.vue').length, 1);
assert.equal(inspectVue('<template><UiButton to="/jobs" /></template>', 'demo.vue').length, 1);
assert.equal(inspectVue('<template><template #actions><UiLink purpose="record" to="/jobs" /></template></template>', 'demo.vue').length, 1);
assert.deepEqual(inspectVue('<template><UiButton icon="jobs" to="/jobs" /><UiLink to="/jobs/one" purpose="record" /></template>', 'demo.vue'), []);
assert.equal(inspectBlade('<a href="{{ route(\'jobs\') }}">Jobs</a>', 'demo.blade.php').length, 1);
assert.equal(inspectBlade('<x-action :href="route(\'jobs\')">Jobs</x-action>', 'demo.blade.php').length, 1);
assert.deepEqual(inspectBlade('<x-action icon="briefcase" :href="route(\'jobs\')" /><x-content-link purpose="record" href="/jobs/one" />', 'demo.blade.php'), []);

const paths = (staged ? git('diff', '--cached', '--name-only', '--diff-filter=ACMR', '-z', '--', ...sourceDirectories).split('\0') : workingFiles())
    .filter(file => file.endsWith('.vue') || file.endsWith('.blade.php'));
const errors = paths.flatMap(file => {
    const text = readSource(file);
    return (file.endsWith('.vue') ? inspectVue : inspectBlade)(text, file);
});

if (errors.length) {
    console.error(errors.join('\n'));
    process.exitCode = 1;
} else {
    console.log('Кнопки перехода и смысловые ссылки проверены.');
}
