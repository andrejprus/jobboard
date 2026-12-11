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
    artifact(name + '.md', '# ' + title + '\n\n' + sections.join('\n\n') + '\n');
}

function artifact(name, content) {
    const target = new URL('docs/execution/' + name, root);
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
        route.redirect ? 'Перенаправление' : route.component ? 'Зарегистрирован' : 'Компонент не определён',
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

const componentPaths = new Set(files);
const vuePages = frontend.filter((route) => !route.redirect);
const layoutPaths = [...new Set(vuePages.map(({ layout }) => layout).filter(Boolean))].sort(sort);
const vueModule = (path) => path?.match(/^resources\/js\/modules\/([^/]+)/u)?.[1] ?? 'shared';
const visualScenarios = new Map(visualPages.map((page) => [page.route, page]));
const routeAudit = routeAuditManifest(vuePages);
const auditByRoute = new Map(routeAudit.map((entry) => [entry.name, entry]));
artifact('VISUAL_ROUTES.json', JSON.stringify({ schema: 1, routes: routeAudit }, null, 2) + '\n');
for (const { route, path } of visualPages) {
    if (!vuePages.some((entry) => entry.name === route && entry.path === path.split('?')[0])) {
        throw new Error('Визуальный сценарий не соответствует зарегистрированной странице: ' + route);
    }
}
document('VISUAL_COVERAGE', 'Матрица визуального покрытия', [
    'Реестр формируется из Vue Router. Компонент и макет показывают источник страницы. Ширины, снимки и axe означают наличие штатного сценария. Результат конкретного прогона и обнаруженные дефекты приведены в [отчёте](../reports/premium-design-modernization.md).',
    `Зарегистрировано ${frontend.length} записей Vue Router, из них ${vuePages.length} страниц без перенаправлений. Сценарии этой матрицы назначены ${visualScenarios.size} страницам. Для полноты проверок знаменатель включает каждую зарегистрированную страницу без перенаправления, в том числе параметризованную, однократно на запись маршрута.`,
    'Сценарий проверяет ширины ' + auditWidths.join(', ') + ' px и сохраняет снимки при ' + [...captureSizes.keys()].join(', ') + ' px. `npm run check:responsive` запускает эту выборку. `npm run check:visual-routes` выполняет отдельный обход всего [реестра страниц](VISUAL_ROUTES.json) на 320, 768, 1440 и 3440 px. Флаг `--all-widths` расширяет проверку переполнения до всех ширин. На контрольных ширинах `form-controls.json` регистрирует смонтированные видимые поля и действия без значений полей. Сводка сохраняет выбранные параметры и результаты партий. `npm run check:visual-coverage` сверяет матрицу с фактической регистрацией. Наличие сценария означает зарегистрированную проверку. Для браузерных исходов используйте фактический отчёт прогона.',
    table(['Маршрут', 'Модуль', 'Аудитория и право', 'Макет', 'Компонент', 'Выборка 14 ширин и axe', 'Обход 4 ширин', 'Снимки до / после'], frontend.map((route) => {
        const scenario = visualScenarios.get(route.name);
        const fixture = auditByRoute.get(route.name)?.fixture;
        return [code(route.path), code(vueModule(route.component)), codes(route.access) === '—' ? 'Публичный' : codes(route.access), fileLink(route.layout),
            fileLink(route.component), route.redirect ? 'Перенаправление' : scenario ? 'Сценарий ' + code(scenario.key) : 'Открыто',
            route.redirect ? '—' : fixture ? 'Сценарий' : 'Нет фикстуры', scenario ? code(`${scenario.key}-*.png`) : 'После при запуске'];
    })),
]);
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
artifact('PLATFORM_COVERAGE.json', JSON.stringify({ schema: 1, modules: moduleCoverage, metrics, enumLocales, unclassifiedEnums: unclassified, seeders, navigation, managedConfiguration, unmeasured }, null, 2) + '\n');
document('PLATFORM_COVERAGE', 'Покрытие стандартизации платформы', [
    'Команда `npm run execution:inventory` считывает Vue Router, файлы Vue, маршруты Laravel и схемы API. Машиночитаемые результаты хранятся рядом. Эта матрица измеряет наличие указанных контрактов и файлов. Браузерная приёмка и полнота управляемой конфигурации фиксируются в задачах и журнале проверок. [JSON](PLATFORM_COVERAGE.json) · [Результаты](TEST_RESULTS.md)',
    '## Измеренные признаки\n\n' + table(['Признак', 'Найдено', 'Всего', 'Единица измерения'], metrics.map((metric) => [
        metric.label, metric.numerator, metric.denominator, metric.unit,
    ])),
    'Метрика API учитывает любые операции, включая файлы, перенаправления и исторические URL. Resource засчитывается при прямой ссылке из метода контроллера. Проверки в вызываемых классах и политики проверяются отдельно. [Реестр API](API_REGISTRY.md)',
    '## Модули\n\n' + table(['Модуль', 'Маршруты страниц', 'Файлы Vue', 'Операции API', 'Файлы фабрик', 'Группы Enum', 'Значения Enum'],
        moduleCoverage.map(({ module, pages, components, apiOperations, factories, translatedEnums, enumCases }) =>
            [code(module), pages, components, apiOperations, factories, translatedEnums, enumCases])),
    'Модуль Vue определяется каталогом исходного компонента, модуль API определяется манифестом Laravel. Страницы считаются по маршрутам. Общие файлы входят в `shared`, API без предметного манифеста входит в `legacy`.',
    'Модуль фабрики берётся из каталога, модуль перечисления — из реестра `enums:discover`. Здесь учитываются перечисления с пользовательскими подписями. Наличие фабрики в каталоге не подтверждает полноту её полей. Исходных классов посева в `database/seeders` — ' + seeders.length + '. [Список классов](PLATFORM_COVERAGE.json)',
    '## Установочные переводы Enum\n\n' + table(['Язык', 'Найдено', 'Всего', 'Пропуски'], enumLocales.map(({ locale, found, expected, missing }) =>
        [code(locale), found, expected, codes(missing)])),
    'Знаменатель для каждого языка включает подпись каждого зарегистрированного значения, обязательные описания и подписи технических перечислений. Сверка использует прямые записи файлов по результату `enums:check --json`. Языки берутся из системного набора. Опубликованные переводы дополнительных активных языков проверяет `enums:check --active` на подготовленной базе.',
    'Перечисления без зарегистрированной классификации — ' + codes(unclassified) + '. Они блокируют успешную проверку матрицы.',
    '## Исходные меню\n\n' + table(['Меню', 'Пункты', 'Маршруты', 'Иконки', 'Переводы', 'Разрешения'], navigation.map(({ menu, items, found, expected }) => [
        code(menu), items, ...['routes', 'icons', 'translations', 'permissions'].map((key) => found[key] + ' / ' + expected[key]),
    ])),
    'Маршруты считаются по ссылкам в каждом меню. Иконки проверяются у всех пунктов кабинетов и публичной шапки и у пунктов подвала или гостевых действий с объявленной иконкой. Переводы считаются по меткам пунктов, групп и мобильным меткам для каждого установочного языка. Разрешения считаются по объявлениям доступа в конфигурациях ссылок и маршрутов. [Команды меню](COMMANDS.md#проверки-качества-и-инструменты)',
    '## Управляемая конфигурация\n\n' + table(['Настройка', 'Значение', 'Граница измерения'], [
        ['Цвета светлой темы', editable_colors + ' / ' + stylesheet_colors, 'Разрешённые к публикации роли среди прямых HEX-значений в `light.css`. Псевдонимы CSS и другие группы токенов вне этой метрики.'],
        ['Размеры заголовков светлой темы', managedConfiguration.lightTheme.editableHeadingSizes, 'Настраиваемые масштабы заголовка страницы и заголовка раздела по `ThemeTypography`.'],
        ['Секции вакансии', managedConfiguration.jobDetails.seededSections, 'Записи установочного набора `job-details.json` для одной страницы.'],
        ['Скрываемые ссылки публичной шапки', managedConfiguration.publicHeader.hideableLinks, 'Пункты исходного меню с `hideable: true`. Каталог компаний использует отдельный переключатель.'],
        ['Поля профессиональной формы', managedConfiguration.professionalForm.configurableFields + ' / ' + managedConfiguration.professionalForm.fields,
            'Поля формы `candidate-professional`. У заголовка разрешены изменение подписи и предела. Проверка всех форм учитывается отдельно.'],
    ]),
    '## Открытые измерения\n\n' + table(['Показатель', 'Задача'], unmeasured.map(({ label, task }) => [label, `[${task}](TASKS.md#${task.toLowerCase()})`])),
    'Команда `jobboard:seeders:coverage` отдельно сверяет ключи установленных настроек, языков, справочных записей, стран и каталога иконок с ожидаемыми наборами. Полный состав тем, меню, форм, переводов, регионов и городов находится в предметных проверках и открытых задачах. [Командный протокол](COMMANDS.md)',
]);
for (const { key, missing } of metrics) {
    if (missing?.length) {
        console.error(key + ': ' + missing.join(', '));
        process.exitCode = 1;
    }
}

if (stale.length) {
    console.error('Устарели документы: ' + stale.join(', ') + '. Выполните npm run execution:inventory.');
    process.exitCode = 1;
} else if (!process.exitCode) {
    console.log(JSON.stringify({ vueRoutes: frontend.length, laravelRoutes: backend.length, apiRoutes: api.length, vueComponents: files.length }));
    console.log(checking ? 'EXECUTION INVENTORY VERIFIED' : 'EXECUTION INVENTORY GENERATED');
}
