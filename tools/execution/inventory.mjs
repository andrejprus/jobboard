import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';
import { visualPages, auditWidths, captureSizes, routeAuditManifest } from './visual-pages.mjs';

const root = new URL('../../', import.meta.url);
const cwd = fileURLToPath(root);
const php = process.env.PHP_BIN || 'php';
const options = process.argv.slice(2);
if (options.length > 1 || (options.length === 1 && options[0] !== '--check')) {
    throw new Error('Используйте npm run execution:inventory или npm run execution:inventory -- --check.');
}
const checking = options.includes('--check');
const stale = [];
const sort = (left, right) => left < right ? -1 : left > right ? 1 : 0;
const phpJson = (...args) => JSON.parse(execFileSync(php, args, { cwd, encoding: 'utf8' }));
const vuePath = (component) => typeof component === 'function'
    ? component.toString().match(/["']\/(resources\/js\/[^"']+\.vue)["']/u)?.[1]
    : undefined;

function artifact(name, data) {
    const content = JSON.stringify(data, null, 2) + '\n';
    const target = new URL('tools/execution/inventories/' + name, root);
    if (!checking) {
        writeFileSync(target, content);
    } else if (!existsSync(target) || readFileSync(target, 'utf8') !== content) {
        stale.push(name);
    }
}

function collectRoutes(records, groups, parent = '', layout, inherited = {}) {
    return records.flatMap((record) => {
        const path = record.path.startsWith('/') ? record.path : (parent + '/' + record.path).replace(/\/$/u, '') || '/';
        const meta = { ...inherited, ...record.meta };
        if (record.children) return collectRoutes(record.children, groups, path.replace(/\/$/u, ''), vuePath(record.component), meta);

        const access = [meta.cabinet, meta.role, meta.ability, meta.guestOnly ? 'гость' : undefined,
            meta.requiresAuth && !meta.cabinet ? 'сессия' : undefined].filter(Boolean);
        const component = vuePath(record.component);
        return [{
            path, name: record.name, layout, component, access,
            group: groups({ name: record.name, meta }).join(', '),
            redirect: Boolean(meta.legacy || record.redirect),
        }];
    });
}

const vite = await createServer({
    root: cwd,
    configFile: false,
    resolve: { alias: { '@': fileURLToPath(new URL('resources/js', root)) } },
    server: { middlewareMode: true, hmr: false, watch: null },
    optimizeDeps: { noDiscovery: true, include: [] },
});
let frontend;
try {
    const { routes } = await vite.ssrLoadModule('/resources/js/router/records.js');
    const { routeLanguageGroups } = await vite.ssrLoadModule('/resources/js/localization/groups.ts');
    frontend = collectRoutes(routes, routeLanguageGroups);
} finally {
    await vite.close();
}

const pageTemplates = Object.fromEntries(frontend
    .filter((route) => route.name !== 'not-found')
    .map(({ name, path }) => [name, path]).sort(([a], [b]) => sort(a, b)));
const pagePathFile = new URL('resources/js/generated/pagePaths.ts', root);
const pagePathSource = '// Generated from named Vue Router records by npm run execution:inventory.\n'
    + 'export const pageTemplates = ' + JSON.stringify(pageTemplates, null, 4) + ' as const;\n';
if (checking) {
    if (!existsSync(pagePathFile) || readFileSync(pagePathFile, 'utf8') !== pagePathSource) stale.push('pagePaths.ts');
} else {
    writeFileSync(pagePathFile, pagePathSource);
}

const backend = phpJson('artisan', 'route:list', '--json', '--no-ansi')
    .sort((left, right) => sort(left.uri, right.uri) || sort(left.method, right.method));
const api = phpJson('tools/perf/inventory.php', '--details');
const contracts = JSON.parse(readFileSync(new URL('resources/contracts/core.json', root), 'utf8')).operations;
const backendByHandler = new Map(backend.map((route) => [route.uri + '#' + route.method, route]));

artifact('routes.json', { frontend, backend: backend.map(({ uri, method, name, action, middleware: stack }) =>
    ({ uri, method, name, action, middleware: stack })) });
artifact('api.json', api.map(operation => {
    if (!backendByHandler.has(operation.uri.slice(1) + '#' + operation.methods.join('|'))) {
        throw new Error('Маршрут API отсутствует в Laravel: ' + operation.uri);
    }
    return { ...operation, schema: contracts[operation.name]?.schema ?? null };
}));

const files = ['resources/js/', 'resources/views/'].flatMap(source =>
    readdirSync(new URL(source, root), { recursive: true, withFileTypes: true }))
    .filter((entry) => entry.isFile() && entry.name.endsWith('.vue'))
    .map((entry) => relative(cwd, join(entry.parentPath, entry.name)).split(sep).join('/'))
    .sort(sort);
const componentRows = files.map((path) => {
    const view = frontend.filter((route) => route.component === path).map(({ name }) => name).filter(Boolean);
    const kind = path.startsWith('resources/views/') ? 'Серверный' : path.includes('/pages/') ? 'Страница' : path.includes('/layouts/') ? 'Макет' : path.startsWith('resources/js/components/') ? 'Общий' : 'Модульный';
    const typed = /<script[^>]+lang=["']ts["']/u.test(readFileSync(new URL(path, root), 'utf8'));
    return { path, kind, typed, routes: view };
});
artifact('components.json', componentRows);

const componentPaths = new Set(files);
const vuePages = frontend.filter((route) => !route.redirect);
for (const { component, path } of vuePages) {
    if (!component?.includes('/pages/')) throw new Error('Вынесите страницу маршрута ' + path + ' в каталог pages модуля.');
}
const layoutPaths = [...new Set(vuePages.map(({ layout }) => layout).filter(Boolean))].sort(sort);
const vueModule = (path) => path?.startsWith('resources/views/') ? 'server-views' : path?.match(/^resources\/js\/modules\/([^/]+)/u)?.[1] ?? 'shared';
const visualScenarios = new Map(visualPages.map((page) => [page.route, page]));
const routeAudit = routeAuditManifest(vuePages);
const auditByRoute = new Map(routeAudit.map((entry) => [entry.name, entry]));
artifact('VISUAL_ROUTES.json', { schema: 1, routes: routeAudit });
for (const { route, path } of visualPages) {
    if (!vuePages.some((entry) => entry.name === route && entry.path === path.split('?')[0])) {
        throw new Error('Визуальный сценарий не соответствует зарегистрированной странице: ' + route);
    }
}
artifact('visual-coverage.json', { widths: auditWidths, captureSizes: [...captureSizes.keys()], pages: frontend.map(({ name, path, layout, component, access, redirect }) =>
    ({ name, path, layout, component, access, redirect, scenario: visualScenarios.get(name)?.key ?? null, fixture: auditByRoute.get(name)?.fixture ?? null })) });

const moduleSlug = (str) => str.replace(/([a-z])([A-Z])/gu, '$1-$2').toLowerCase();
const discovery = spawnSync(php, ['artisan', 'enums:discover', '--no-ansi'], { cwd, encoding: 'utf8' });
if (discovery.error || !discovery.stdout?.trim()) {
    throw new Error(discovery.error?.message || discovery.stderr?.trim() || 'Сбой чтения реестра Enum.');
}
const { groups, technical, unclassified } = JSON.parse(discovery.stdout);
if (discovery.status !== 0) {
    console.error('Нет классификации перечислений: ' + unclassified.join(', '));
    process.exitCode = 1;
}
const enumGroups = Object.values(groups);
const enumCheck = spawnSync(php, ['artisan', 'enums:check', '--json', '--no-ansi'], { cwd, encoding: 'utf8' });
if (enumCheck.error || !enumCheck.stdout?.trim()) {
    throw new Error(enumCheck.error?.message || enumCheck.stderr?.trim() || 'Сбой проверки переводов Enum.');
}
const { missing: missingEnumLabels } = JSON.parse(enumCheck.stdout);
const { locales } = JSON.parse(readFileSync(new URL('database/data/system/locales.json', root), 'utf8'));
const localesInOrder = Object.keys(locales).sort(sort);
const requiredEnumLabels = enumGroups.flatMap(({ cases }) => cases).reduce((total, entry) => total + (entry.description_key ? 2 : 1), 0);
const requiredEnumTranslations = requiredEnumLabels + Object.keys(technical).length;
const enumLocales = localesInOrder.map((locale) => {
    if (!existsSync(new URL(`lang/${locale}/`, root))) throw new Error('Нет языкового каталога для ' + locale);
    const missing = missingEnumLabels[locale] ?? [];
    return { locale, expected: requiredEnumTranslations, found: requiredEnumTranslations - missing.length, missing };
});
if (enumCheck.status !== 0) {
    console.error('Переводы Enum содержат ошибки. Подробности печатает php artisan enums:check --json.');
    process.exitCode = 1;
}
const factories = readdirSync(new URL('database/factories/', root), { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile() && entry.name.endsWith('Factory.php'))
    .map((entry) => {
        const [directory] = relative(fileURLToPath(new URL('database/factories/', root)), entry.parentPath).split(sep);
        return directory ? moduleSlug(directory) : 'shared';
    });
const seeders = readdirSync(new URL('database/seeders/', root), { withFileTypes: true })
    .filter((entry) => entry.isFile() && entry.name.endsWith('Seeder.php'))
    .map((entry) => entry.name).sort(sort);
const modules = [...new Set([...files.map(vueModule), ...api.map(({ module }) => module ?? 'legacy'),
    ...factories, ...enumGroups.map(({ module }) => moduleSlug(module))])].sort(sort);
const moduleCoverage = modules.map((module) => ({
    module,
    pages: vuePages.filter(({ component }) => vueModule(component) === module).length,
    components: files.filter((path) => vueModule(path) === module).length,
    apiOperations: api.filter((route) => (route.module ?? 'legacy') === module).length,
    factories: factories.filter((owner) => owner === module).length,
    translatedEnums: enumGroups.filter((group) => moduleSlug(group.module) === module).length,
    enumCases: enumGroups.filter((group) => moduleSlug(group.module) === module).reduce((total, { cases }) => total + cases.length, 0),
}));
const metrics = [
    { key: 'page-components', label: 'Компонент страницы найден', unit: 'Маршруты Vue без перенаправлений',
        numerator: vuePages.filter(({ component }) => componentPaths.has(component)).length, denominator: vuePages.length,
        missing: vuePages.filter(({ component }) => !componentPaths.has(component)).map(({ path }) => path) },
    { key: 'layouts', label: 'Файл макета найден', unit: 'Уникальные ссылки на макеты маршрутов Vue',
        numerator: layoutPaths.filter((path) => componentPaths.has(path)).length, denominator: layoutPaths.length,
        missing: layoutPaths.filter((path) => !componentPaths.has(path)) },
    { key: 'api-schemas', label: 'Схема ответа в core.json', unit: 'Зарегистрированные операции API',
        numerator: api.filter(({ name }) => Boolean(contracts[name]?.schema)).length, denominator: api.length },
    { key: 'api-resource-references', label: 'Явная ссылка на Resource в методе', unit: 'Зарегистрированные операции API',
        numerator: api.filter(({ contracts }) => contracts.some((type) => type.startsWith('App\\Http\\Resources\\'))).length, denominator: api.length },
];
const navigationAudit = spawnSync(process.execPath, ['tools/execution/navigation.mjs', 'check', '--json'], { cwd, encoding: 'utf8' });
if (navigationAudit.error || !navigationAudit.stdout?.trim()) {
    throw new Error(navigationAudit.error?.message || navigationAudit.stderr?.trim() || 'Сбой проверки навигации.');
}
const navigation = JSON.parse(navigationAudit.stdout);
if (navigationAudit.status !== 0) {
    console.error('Навигация содержит ошибки. Подробности печатает jobboard:menus:check --json.');
    process.exitCode = 1;
}
const themeAudit = execFileSync(php, ['tools/execution/platform-theme.php'], { cwd, encoding: 'utf8' });
const { editable_colors, stylesheet_colors, editable_heading_sizes } = JSON.parse(themeAudit.split(/\r?\n/u, 1)[0]);
const expectedJson = (relativePath) => JSON.parse(readFileSync(new URL(relativePath, root), 'utf8'));
const professionalForm = expectedJson('database/data/forms/candidate-professional.json');
const managedConfiguration = {
    lightTheme: { editableColors: editable_colors, directColors: stylesheet_colors, editableHeadingSizes: editable_heading_sizes },
    jobDetails: { seededSections: expectedJson('database/data/pages/job-details.json').length },
    publicHeader: { hideableLinks: expectedJson('database/data/navigation/public.json').hideable.length },
    professionalForm: {
        code: professionalForm.code,
        version: professionalForm.version,
        fields: professionalForm.fields.length,
        configurableFields: professionalForm.fields.filter(({ key }) => key === 'headline').length,
    },
};
const unmeasured = [
    { key: 'menu-coverage', task: 'UI-006', label: 'Посеянные меню и пункты' },
    { key: 'page-registry', task: 'UI-007', label: 'Административные страницы, секции, таблицы и фильтры' },
    { key: 'field-coverage', task: 'VAL-003', label: 'Формы, поля и сквозная валидация' },
    { key: 'design-token-coverage', task: 'UI-005', label: 'Управляемые токены и варианты компонентов' },
    { key: 'system-data-coverage', task: 'ADMIN-002', label: 'Все установленные наборы, фабрики и управляемые параметры' },
    { key: 'localized-registries', task: 'I18N-002', label: 'Локализация новых управляемых реестров' },
    { key: 'authorization-coverage', task: 'TEST-003', label: 'Сквозная матрица ролей, разрешений и маршрутов' },
];
artifact('PLATFORM_COVERAGE.json', { schema: 1, modules: moduleCoverage, metrics, enumLocales, unclassifiedEnums: unclassified, seeders, navigation, managedConfiguration, unmeasured });
for (const { key, missing } of metrics) {
    if (missing?.length) {
        console.error(key + ': ' + missing.join(', '));
        process.exitCode = 1;
    }
}

if (stale.length) {
    console.error('Устарели реестры: ' + stale.join(', ') + '. Выполните npm run execution:inventory.');
    process.exitCode = 1;
} else if (!process.exitCode) {
    console.log(JSON.stringify({ vueRoutes: frontend.length, laravelRoutes: backend.length, apiRoutes: api.length, vueComponents: files.length }));
    console.log(checking ? 'EXECUTION INVENTORY VERIFIED' : 'EXECUTION INVENTORY GENERATED');
}
