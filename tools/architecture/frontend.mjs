import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { existsSync, globSync, readFileSync, readdirSync, statSync } from 'node:fs';
import path from 'node:path';
import ts from 'typescript';
import { parse } from 'vue/compiler-sfc';
import { navSections as admin } from '../../resources/js/modules/admin/nav.js';
import { navSections as candidate } from '../../resources/js/modules/candidate/nav.js';
import { navSections as employer } from '../../resources/js/modules/employer/nav.js';
import { phpCatalogs, phpFrontendEntries } from '../localization/catalogs.mjs';

const root = path.resolve(import.meta.dirname, '../..');
const frontend = path.join(root, 'resources/js');
const read = (file) => readFileSync(file, 'utf8');
const relative = (file) => path.relative(root, file).split(path.sep).join('/');
const invalid = [];
const recorded = new Map();
const knownFiles = new Set();
const dependencyNames = new Set();
const imports = new Map();
const graph = new Map();
const iconPackage = '@lucide/vue';
const registryPaths = ['resources/js/components/icons/registry.ts', 'resources/js/components/icons/extraRegistry.ts'];
const chartPath = 'resources/js/components/charts/UiChart.vue';
const requiredDirectories = [
    'api', 'composables', 'modules', 'router', 'stores', 'types', 'utils', 'localization',
    ...['ui', 'forms', 'layouts', 'navigation', 'feedback', 'data-display', 'overlays', 'icons', 'charts', 'tables',
        'jobs', 'candidates', 'companies', 'applications', 'resumes', 'messages', 'dashboard'].map((name) => `components/${name}`),
    ...['admin', 'candidate', 'employer', 'jobs', 'companies', 'resumes', 'applications', 'recruitment', 'interviews',
        'talent-pool', 'offers', 'messaging', 'notifications', 'analytics', 'reports', 'settings'].map((name) => `modules/${name}`),
];

function files(directory) {
    if (!existsSync(directory)) return [];
    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const file = path.join(directory, entry.name);
        return entry.isDirectory() ? files(file) : [file];
    });
}

// Integrity checks belong in download and import services, outside the interface.
const interfaceFiles = ['resources/{views,js}/**/*.vue', 'resources/js/localization/locales/*.json', 'resources/js/modules/public/content/*.json'];
for (const file of globSync(interfaceFiles, { cwd: root })) {
    const source = read(path.join(root, file));
    const unsafe = /sha[-_ ]?256|\b(?:public\.app\.digest|admin\.taxonomy\.checksum)\b/iu.test(source)
        || /(?:\{\{[^}]*|(?:v-text|v-html|:(?:title|label|message|alt|value|aria-[\w-]+|data-[\w-]+))="[^"]*)\b(?:checksum|editorial_checksum|source_hash|report\.revision)\b/iu.test(source)
        || (file.endsWith('AvatarCatalogPanel.vue') && source.includes('preview.key'))
        || (file.endsWith('AvatarMaintenancePanel.vue') && source.includes('item.key'));
    if (unsafe) {
        invalid.push('Уберите контрольную сумму из интерфейса в ' + file);
    }
}

for (const directory of requiredDirectories) {
    const sources = files(path.join(frontend, directory));
    if (!sources.some((file) => !file.split(path.sep).includes('tests'))) invalid.push(`Missing frontend code in ${directory}`);
}

function report(code, file, value) {
    const loc = relative(file);
    const digest = createHash('sha256').update(value.trim().replace(/\s+/gu, ' ')).digest('hex').slice(0, 20);
    const id = `${code}:${loc}:${digest}`;
    const previous = recorded.get(id) ?? { count: 0, message: `${code} ${loc} ${JSON.stringify(value.trim().slice(0, 120))}` };
    previous.count++;
    recorded.set(id, previous);
}

function reference(file, specifier, dynamic) {
    if (!specifier || /^(?:node:|virtual:)/.test(specifier)) return;
    if (/^(?:lucide-vue-next(?:\/|$)|@heroicons\/|heroicons(?:\/|$)|@tabler\/icons-vue(?:\/|$))/.test(specifier)) {
        invalid.push(`Use ${iconPackage} through UiIcon instead of ${specifier} in ${relative(file)}`);
    }
    if ((specifier === iconPackage || specifier.startsWith(iconPackage + '/'))
        && (!registryPaths.includes(relative(file)) || dynamic || specifier !== iconPackage)) {
        invalid.push(`Lucide imports belong in the central icon registry and must be static in ${relative(file)}`);
    }
    if (!specifier.startsWith('.') && !specifier.startsWith('@/')) {
        const parts = specifier.split('/');
        dependencyNames.add(parts.slice(0, parts[0].startsWith('@') ? 2 : 1).join('/'));
        return;
    }

    const base = specifier.startsWith('@/') ? path.join(frontend, specifier.slice(2)) : path.resolve(path.dirname(file), specifier);
    const end = base.split('?')[0];
    const target = [end, `${end}.js`, `${end}.ts`, `${end}.vue`, path.join(end, 'index.js'), path.join(end, 'index.ts')]
        .find((candidate) => existsSync(candidate) && statSync(candidate).isFile());
    if (!target) {
        if (file.startsWith(frontend)) invalid.push(`Unresolved import ${relative(file)} → ${specifier}`);
        return;
    }

    imports.set(target, (imports.get(target) ?? 0) + 1);
    if (file.startsWith(frontend) && file.endsWith('.vue') && /^(?:resources\/js\/api\/(?:client|scoped|admin|candidate|employer))\.ts$/.test(relative(target))) {
        invalid.push(`Vue component must import a feature API: ${relative(file)} → ${relative(target)}`);
    }
    if (file.startsWith(frontend) && relative(target).startsWith('resources/js/modules/') && relative(target).includes('/pages/')) {
        const from = relative(file);
        if (!(from.startsWith('resources/js/router/') || from.includes('/pages/') || /\/routes\.[jt]s$/.test(from))) {
            invalid.push(`Import a feature page from routing or another page: ${from} → ${relative(target)}`);
        }
    }
    if (!dynamic && file.startsWith(frontend) && target.startsWith(frontend) && knownFiles.has(target)) {
        graph.get(file).add(target);
    }
}

const requestReceivers = new Set(['api', 'client', 'http', 'candidateApi', 'employerApi', 'adminApi']);
const requestMethods = new Set(['get', 'post', 'put', 'patch', 'delete']);

function hasInlineRequestPath(node) {
    if (ts.isStringLiteralLike(node)) return node.text.startsWith('/');
    if (ts.isTemplateExpression(node)) return node.head.text.startsWith('/');
    if (ts.isArrowFunction(node)) return hasInlineRequestPath(node.body);
    if (ts.isConditionalExpression(node)) return hasInlineRequestPath(node.whenTrue) || hasInlineRequestPath(node.whenFalse);
    if (ts.isParenthesizedExpression(node)) return hasInlineRequestPath(node.expression);
    if (ts.isBinaryExpression(node) && node.operatorToken.kind === ts.SyntaxKind.PlusToken) return hasInlineRequestPath(node.left);
    return false;
}

function isNativeConfirmation(call) {
    return ts.isPropertyAccessExpression(call) && ts.isIdentifier(call.expression)
        && ['window', 'globalThis'].includes(call.expression.text) && call.name.text === 'confirm';
}

const decisions = ts.createSourceFile('checks.ts', 'window.confirm(); globalThis.confirm(); editor.confirm();', ts.ScriptTarget.Latest);
assert.deepEqual(decisions.statements.map(node => isNativeConfirmation(node.expression.expression)), [true, true, false]);

function importsIn(file, content, template = '') {
    const source = ts.createSourceFile(file + '.ts', content, ts.ScriptTarget.Latest, true, ts.ScriptKind.TS);
    const declared = [];
    const identifiers = new Set();
    function walk(node) {
        if (node.kind === ts.SyntaxKind.AnyKeyword && file.startsWith(frontend)) report('explicit-any', file, node.getText(source));
        if (file.startsWith(frontend) && ts.isCallExpression(node) && isNativeConfirmation(node.expression)) {
            const { line } = source.getLineAndCharacterOfPosition(node.getStart(source));
            invalid.push('Use UiConfirmDialog for confirmation in ' + relative(file) + ':' + (line + 1));
        }
        if (file.startsWith(frontend) && file.endsWith('.vue') && ts.isCallExpression(node) && ts.isIdentifier(node.expression) && node.expression.text === 'fetch') {
            invalid.push(`Vue component must use the shared HTTP transport: ${relative(file)}`);
        }
        if (file.startsWith(frontend) && ts.isCallExpression(node) && node.arguments.length) {
            const call = node.expression;
            const httpRequest = ts.isPropertyAccessExpression(call) && ts.isIdentifier(call.expression)
                && requestReceivers.has(call.expression.text) && requestMethods.has(call.name.text);
            if ((httpRequest || (ts.isIdentifier(call) && call.text === 'useWorkspaceData')) && hasInlineRequestPath(node.arguments[0])) {
                const { line } = source.getLineAndCharacterOfPosition(node.getStart(source));
                invalid.push(`Используйте именованный маршрут Laravel для запроса: ${relative(file)}:${line + 1}`);
            }
        }
        if (ts.isImportDeclaration(node)) {
            reference(file, node.moduleSpecifier.text, false);
            const clause = node.importClause;
            if (node.moduleSpecifier.text === iconPackage
                && (clause?.name || !clause?.namedBindings || !ts.isNamedImports(clause.namedBindings)
                    || clause.namedBindings.elements.some((binding) => (binding.propertyName ?? binding.name).text === 'icons'))) {
                invalid.push(`Import individual Lucide icons by name in ${relative(file)}`);
            }
            if (clause?.name) declared.push(clause.name.text);
            if (clause?.namedBindings && ts.isNamespaceImport(clause.namedBindings)) declared.push(clause.namedBindings.name.text);
            if (clause?.namedBindings && ts.isNamedImports(clause.namedBindings)) {
                declared.push(...clause.namedBindings.elements.map((binding) => binding.name.text));
            }
            return;
        }
        if (ts.isExportDeclaration(node) && node.moduleSpecifier) {
            reference(file, node.moduleSpecifier.text, false);
            if (node.moduleSpecifier.text === iconPackage) invalid.push(`Re-export semantic icon names through UiIcon in ${relative(file)}`);
        }
        if (ts.isCallExpression(node) && node.expression.kind === ts.SyntaxKind.ImportKeyword && ts.isStringLiteral(node.arguments[0])) {
            reference(file, node.arguments[0].text, true);
        }
        if (ts.isCallExpression(node) && ts.isPropertyAccessExpression(node.expression)
            && ts.isMetaProperty(node.expression.expression)
            && node.expression.expression.keywordToken === ts.SyntaxKind.ImportKeyword) {
            const [specifier] = node.arguments;
            const method = node.expression.name.text;
            const installedPackage = '/node_modules/';
            if (specifier && ts.isStringLiteral(specifier) && method === 'resolve') {
                reference(file, specifier.text, false);
            }
            if (specifier && ts.isStringLiteral(specifier) && method === 'glob' && specifier.text.startsWith(installedPackage)) {
                if (globSync(specifier.text.slice(1), { cwd: root }).length === 0) {
                    invalid.push(`Unresolved installed asset glob ${relative(file)} → ${specifier.text}`);
                } else {
                    reference(file, specifier.text.slice(installedPackage.length), true);
                }
            }
        }
        if (ts.isIdentifier(node)) identifiers.add(node.text);
        ts.forEachChild(node, walk);
    }
    walk(source);

    if (file.startsWith(frontend)) {
        const labels = new Set(template.match(/[\p{L}\p{N}_$-]+/gu) ?? []);
        for (const identifier of declared) {
            const kebab = identifier.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();
            if (!identifiers.has(identifier) && !labels.has(identifier) && !labels.has(kebab)) report('unused-import', file, identifier);
        }
    }
}

const textAttributes = new Set(['alt', 'aria-label', 'aria-description', 'caption', 'description', 'empty-text', 'empty-title', 'error-message', 'label', 'placeholder', 'title']);
const compositeRoles = new Map([
    ['alertdialog', 'UiConfirmDialog'],
    ['dialog', 'UiModal, UiDrawer or UiSheet'],
    ['menu', 'UiDropdown'],
    ['tablist', 'UiTabs'],
    ['combobox', 'FormCombobox'],
    ['listbox', 'FormSelect, FormCombobox or FormMultiSelect'],
]);
const { catalogs: php } = phpCatalogs(root, true);
const locale = (code) => ({ ...JSON.parse(read(path.join(frontend, `localization/locales/${code}.json`))), ...Object.fromEntries(phpFrontendEntries(php[code])) });
const english = locale('en');
const russian = locale('ru');

// Page templates compose the library. HTML belongs to the underlying components.
function requiresComponent(node) {
    return node.type === 1 && ((node.tagType === 0 && node.tag !== 'template')
        || node.props.some((prop) => prop.type === 7 && prop.name === 'html'));
}

const sample = parse('<template><UiRegion><template #footer><span /></template></UiRegion><UiText v-html="html"/></template>').descriptor.template.ast;
const [region, unsafeText] = sample.children;
const [slot] = region.children;
assert.deepEqual([region, slot, slot.children[0], unsafeText].map(requiresComponent), [false, false, true, true]);

for (const file of files(path.join(root, 'resources/views'))) {
    const sourcePath = relative(file);
    if (sourcePath.endsWith('.php')) invalid.push('Use a Vue component for ' + sourcePath);
}

function templateIn(file, rootNode) {
    const sourcePath = relative(file);
    const page = sourcePath.includes('/pages/') || sourcePath === 'resources/js/App.vue';
    const moduleComponent = sourcePath.startsWith('resources/js/modules/');
    function walk(node, ignored = false) {
        if (page && requiresComponent(node)) invalid.push('Compose the page from components in ' + sourcePath + ':' + node.loc.start.line);
        const skip = ignored || ['style', 'script', 'code', 'pre'].includes(node.tag);
        // Chart axes and geographic coordinates need an SVG viewport. Map pictograms still use UiIcon.
        const geographicViewport = sourcePath === 'resources/js/components/geography/CompanyOfficeMap.vue'
            && node.children?.some((child) => child.tag === 'image')
            && node.children.every((child) => !child.tag || ['image', 'foreignObject'].includes(child.tag));
        if (!skip && node.tag === 'svg' && sourcePath !== chartPath && !geographicViewport) {
            invalid.push(`Use UiIcon for inline pictograms in ${sourcePath}:${node.loc.start.line}`);
        }
        if (!skip && node.tag === 'UiConfirmDialog') {
            const props = new Set(node.props.map(prop => prop.arg?.content ?? prop.name));
            if (!props.has('bind') && (!props.has('title') || !props.has('description'))) {
                invalid.push('Provide a title and description for UiConfirmDialog in ' + sourcePath + ':' + node.loc.start.line);
            }
        }
        if (!skip && moduleComponent && node.type === 1 && node.tagType === 0) {
            const role = node.props.find((prop) => prop.type === 6 && prop.name === 'role')?.value?.content;
            const shared = compositeRoles.get(node.tag === 'dialog' ? 'dialog' : role);
            if (shared) invalid.push(`Use ${shared} from the component library in ${relative(file)}:${node.loc.start.line}`);
        }
        if (!skip && node.type === 2 && /\p{L}{2}/u.test(node.content)) report('literal-display-text', file, node.content);
        if (!skip && node.type === 2 && /\p{Emoji_Presentation}|\p{Extended_Pictographic}\uFE0F/u.test(node.content)) {
            invalid.push(`Use UiIcon for template pictograms in ${relative(file)}`);
        }
        if (!skip) for (const prop of node.props ?? []) {
            if (prop.type === 6 && prop.name === 'style') report('static-inline-style', file, prop.value?.content ?? 'style');
            if (prop.type === 6 && textAttributes.has(prop.name) && /\p{L}{2}/u.test(prop.value?.content ?? '')) {
                report('literal-display-text', file, `${prop.name}=${prop.value.content}`);
            }
        }
        for (const child of node.children ?? []) {
            if (typeof child === 'object') walk(child, skip);
        }
    }
    walk(rootNode);
}

function localeKeys(text, file) {
    for (const [, key] of text.matchAll(/\b(?:language\.text|uiText|t)\(\s*['"]([\w-]+(?:\.[\w-]+)+)['"]\s*[,)]/g)) {
        if (!english[key]?.trim()) invalid.push(`Missing default locale key ${key} in ${relative(file)}`);
    }
}

for (const file of files(frontend).filter((file) => /\.(?:vue|js|ts)$/.test(file) && !file.split(path.sep).includes('tests'))) {
    knownFiles.add(file);
    graph.set(file, new Set());
}

const sharedComponents = new Map();
for (const file of knownFiles) {
    if (!file.endsWith('.vue') || !relative(file).startsWith('resources/js/components/')) continue;
    const name = path.basename(file).toLowerCase();
    const shared = sharedComponents.get(name);
    if (shared) invalid.push(`Duplicate shared component name: ${relative(shared)} and ${relative(file)}`);
    sharedComponents.set(name, file);
}
for (const file of knownFiles) {
    if (!relative(file).startsWith('resources/js/modules/')) continue;
    const shared = sharedComponents.get(path.basename(file).toLowerCase());
    if (shared) invalid.push(`Reuse ${relative(shared)} in place of ${relative(file)}`);
}

const assetTools = files(path.join(root, 'tools/assets')).filter((file) => file.endsWith('.mjs'));
for (const file of [...knownFiles, ...assetTools]) {
    const raw = read(file);
    if (file.endsWith('.vue')) {
        const { descriptor, errors } = parse(raw, { filename: file });
        if (errors.length) invalid.push(`Invalid Vue SFC ${relative(file)}`);
        for (const script of [descriptor.script, descriptor.scriptSetup]) {
            if (script) importsIn(file, script.content, descriptor.template?.content);
        }
        if (knownFiles.has(file) && descriptor.template?.ast) templateIn(file, descriptor.template.ast);
    } else {
        importsIn(file, raw);
    }
    if (knownFiles.has(file)) localeKeys(raw, file);
}

for (const [sectionName, sections] of Object.entries({ admin, candidate, employer })) {
    for (const section of sections) {
        const prefix = `navigation.${sectionName}`;
        const keys = section.label ? [`${prefix}.section.${section.id}`] : [];
        for (const item of section.items) {
            keys.push(item.labelKey ?? `${prefix}.${item.id}`);
            if (item.mobileLabel) keys.push(`${prefix}.mobile.${item.id}`);
        }
        for (const key of keys) {
            if (!english[key]?.trim() || !russian[key]?.trim()) invalid.push(`Missing local navigation label ${key}`);
        }
    }
}
for (const [key, value] of Object.entries(russian)) {
    if (!english[key]?.trim() || !value.trim()) invalid.push(`Empty or unknown Russian locale key ${key}`);
}

for (const file of knownFiles) {
    if (file.endsWith('.vue') && file !== path.join(frontend, 'App.vue') && !imports.has(file)) {
        report('unreferenced-component', file, path.basename(file));
    }
}

const visiting = new Set();
const visited = new Set();
const trace = [];
const cycles = new Set();
function visit(file) {
    if (visiting.has(file)) {
        cycles.add(trace.slice(trace.indexOf(file)).map(relative).sort().join(' ↔ '));
        return;
    }
    if (visited.has(file)) return;
    visiting.add(file);
    trace.push(file);
    for (const next of graph.get(file)) visit(next);
    trace.pop();
    visiting.delete(file);
    visited.add(file);
}
for (const file of knownFiles) visit(file);
for (const cycle of cycles) invalid.push(`Static import cycle: ${cycle}`);

const dependencies = JSON.parse(read(path.join(root, 'package.json'))).dependencies;
const installed = JSON.parse(read(path.join(root, 'package-lock.json'))).packages;
for (const file of files(path.join(root, 'resources/scss'))) {
    const scss = read(file);
    for (const [, specifier] of scss.matchAll(/@(?:import|use)\s+['"]([@\w/.-]+)['"]/g)) reference(file, specifier, false);
}
if (Object.keys(installed).some((entry) => /(?:^|\/)node_modules\/(?:lucide-vue-next$|@heroicons\/|heroicons$|@tabler\/icons-vue$)/.test(entry))) {
    invalid.push(`The lock file must use ${iconPackage} and contain no other icon library`);
}
for (const dependency of Object.keys(dependencies)) {
    if (!dependencyNames.has(dependency)) invalid.push(`Runtime dependency has no source import: ${dependency}`);
}

if (process.argv.includes('--report-current')) {
    console.log(JSON.stringify(Object.fromEntries([...recorded].sort().map(([key, { count }]) => [key, count])), null, 2));
    process.exitCode = invalid.length ? 1 : 0;
    if (invalid.length) console.error(invalid.join('\n'));
} else {
    const baseline = JSON.parse(read(path.join(import.meta.dirname, 'frontend-baseline.json')));
    const review = [];
    for (const [id, { count, message }] of recorded) {
        if (count > (baseline[id] ?? 0)) review.push(message);
    }
    for (const [id, count] of Object.entries(baseline)) {
        if (count > (recorded.get(id)?.count ?? 0)) review.push(`Remove stale architecture baseline ${id}`);
    }
    if (invalid.length || review.length) {
        console.error([...invalid, ...review].join('\n'));
        process.exitCode = 1;
    } else {
        const counts = {};
        for (const [id, count] of Object.entries(baseline)) {
            const rule = id.slice(0, id.indexOf(':'));
            counts[rule] = (counts[rule] ?? 0) + count;
        }
        console.log('Reviewed frontend debt:', JSON.stringify(counts));
        console.log('FRONTEND ARCHITECTURE VERIFIED');
    }
}
