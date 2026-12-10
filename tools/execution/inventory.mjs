import { execFileSync } from 'node:child_process';
import { readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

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
const code = (value) => value ? '`' + String(value).replaceAll('|', '&#124;') + '`' : '—';
const codes = (values) => values.length ? values.map(code).join(', ') : '—';
const fileLink = (path) => path ? '[' + path.split('/').at(-1) + '](../../' + path + ')' : '—';
const phpClass = (name) => {
    const [type, action] = name.split('@');
    if (!type.startsWith('App\\')) return code(name);
    const path = 'app/' + type.slice(4).replaceAll('\\', '/') + '.php';
    return fileLink(path) + (action ? ' ' + code(action) : '');
};
const phpJson = (...args) => JSON.parse(execFileSync(php, args, { cwd, encoding: 'utf8' }));
const vuePath = (component) => typeof component === 'function'
    ? component.toString().match(/["']\/(resources\/js\/[^"']+\.vue)["']/u)?.[1]
    : undefined;

function table(headers, rows) {
    return [headers, headers.map(() => '---'), ...rows].map((row) => '| ' + row.join(' | ') + ' |').join('\n');
}

function document(name, title, sections) {
    const target = new URL('docs/execution/' + name + '.md', root);
    const content = '# ' + title + '\n\n' + sections.join('\n\n') + '\n';
    if (!checking) {
        writeFileSync(target, content);
    } else if (readFileSync(target, 'utf8') !== content) {
        stale.push(name + '.md');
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
        if (!component && !meta.legacy && !record.redirect) {
            throw new Error('Не удалось определить компонент маршрута ' + String(record.name));
        }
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

const backend = phpJson('artisan', 'route:list', '--json', '--no-ansi')
    .sort((left, right) => sort(left.uri, right.uri) || sort(left.method, right.method));
const api = phpJson('tools/perf/inventory.php', '--details');
const contracts = JSON.parse(readFileSync(new URL('docs/api-contracts/core.json', root), 'utf8')).operations;
const middleware = (route) => route.middleware.map((value) => value.split('\\').at(-1));
const backendByHandler = new Map(backend.map((route) => [route.uri + '#' + route.method, route]));

document('ROUTE_MATRIX', 'Матрица маршрутов', [
    'Реестр формируется нормальными записями Vue Router и командой `php artisan route:list --json`. Обновление выполняется командой `npm run execution:inventory`. Статус регистрации не заменяет браузерную проверку. Политики записи и ограничения выборок описаны в [реестре API](API_REGISTRY.md).',
    '## Интерфейс Vue\n\n' + table(['URL', 'Имя', 'Область и право', 'Макет', 'Страница', 'Группы переводов', 'Тип'], frontend.map((route) => [
        code(route.path), code(route.name), codes(route.access), fileLink(route.layout), fileLink(route.component), route.group,
        route.redirect ? 'Перенаправление' : 'Зарегистрирован',
    ])),
    '## Маршруты Laravel\n\n' + table(['URL', 'Методы', 'Имя', 'Обработчик', 'Промежуточные проверки'], backend.map((route) => [
        code('/' + (route.uri === '/' ? '' : route.uri)), code(route.method), code(route.name), phpClass(route.action), codes(middleware(route)),
    ])),
    '## Приёмка страниц\n\nДля состояния загрузки, отсутствия данных, ошибки, адаптивности, фокуса и доступности применяются сценарии из [реестра проверок](TEST_RESULTS.md). Подробности предметных связей, полей, управления состояниями и критериев отдельных изменений приведены в [задачах](TASKS.md) и [руководствах модулей](../modules/catalog.md).',
]);

document('API_REGISTRY', 'Реестр конечных точек API', [
    'Источники реестра — маршруты Laravel, отражение параметров Form Request и синтаксическое дерево методов контроллеров. Колонка предметных классов содержит прямые ссылки в методе. Знак «—» означает отсутствие прямой ссылки соответствующего типа. Скрытые политики и контракты вложенных функций уточняются в исходном коде и [руководстве API](../api.md).',
    table(['URL', 'Методы', 'Маршрут и модуль', 'Обработчик', 'Form Request', 'Resource, Action, Query, Policy', 'Проверяемая схема'], api.map((operation) => {
        const route = backendByHandler.get(operation.uri.slice(1) + '#' + operation.methods.join('|'));
        if (!route) throw new Error('Маршрут API отсутствует в Laravel: ' + operation.uri);
        const schema = contracts[operation.name]?.schema;
        return [code(operation.uri), code(operation.methods.join(', ')), [code(operation.name), operation.module ? code(operation.module) : undefined].filter(Boolean).join(' '),
            phpClass(operation.handler), operation.requests.map(phpClass).join(', ') || '—',
            operation.contracts.map(phpClass).join(', ') || '—', code(schema)];
    })),
    '[Матрица промежуточных проверок](ROUTE_MATRIX.md) · [OpenAPI](../api-contracts/openapi.json) · [Измерения API](../performance.md) · [Контрактные тесты](../../tests/Feature/Contracts/)',
]);

const files = readdirSync(new URL('resources/js/', root), { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile() && entry.name.endsWith('.vue'))
    .map((entry) => relative(cwd, join(entry.parentPath, entry.name)).split(sep).join('/'))
    .sort(sort);
const componentRows = files.map((path) => {
    const view = frontend.filter((route) => route.component === path).map(({ name }) => name).filter(Boolean);
    const kind = path.includes('/pages/') ? 'Страница' : path.includes('/layouts/') ? 'Макет' : path.startsWith('resources/js/components/') ? 'Общий' : 'Модульный';
    const typed = /<script[^>]+lang=["']ts["']/u.test(readFileSync(new URL(path, root), 'utf8'));
    return [fileLink(path), code(path.slice(13, path.lastIndexOf('/'))), kind, typed ? 'TypeScript' : 'JavaScript или шаблон', codes(view)];
});
document('COMPONENT_REGISTRY', 'Реестр компонентов Vue', [
    'Инвентаризация всех файлов Vue в `resources/js`. Тип отражает исходный файл. Пригодность, свойства, события, состояния и доступность проверяются под конкретный сценарий. Общие элементы используют [дизайн-систему](../design-system/README.md), формы и иконки проекта.',
    table(['Компонент', 'Каталог', 'Ответственность', 'Исходник', 'Прямой маршрут'], componentRows),
    '[Контракты компонентов](../design-system/components.md) · [Формы](../design-system/forms.md) · [Токены](../design-system/tokens.md) · [Проверки](TEST_RESULTS.md)',
]);

if (stale.length) {
    console.error('Устарели документы: ' + stale.join(', ') + '. Выполните npm run execution:inventory.');
    process.exitCode = 1;
} else {
    console.log(JSON.stringify({ vueRoutes: frontend.length, laravelRoutes: backend.length, apiRoutes: api.length, vueComponents: files.length }));
    console.log(checking ? 'EXECUTION INVENTORY VERIFIED' : 'EXECUTION INVENTORY GENERATED');
}
