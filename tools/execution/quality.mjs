import { spawnSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { existsSync, linkSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { constants } from 'node:os';
import { basename, delimiter, dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { parseArgs, stripVTControlCharacters } from 'node:util';

export const php = process.env.PHP_BIN || 'php';
export const phpTest = (...args) => [process.execPath, 'tools/testing/testing.mjs', 'test', '--compact', ...args];
export const npm = (...args) => ['npm', 'run', ...args];
export const project = fileURLToPath(new URL('../../', import.meta.url));
const enumChecks = [['composer', 'enums:check'], [php, 'artisan', 'enums:check']];
const translationChecks = [
    [php, 'artisan', 'translations:check', '--check-usage'],
    phpTest('tests/Feature/Localization/TranslationRuntimeTest.php'),
];
const audits = [['composer', 'audit', '--locked', '--abandoned=report', '--no-interaction'], ['npm', 'audit']];
const phpstan = [php, 'vendor/bin/phpstan', 'analyse', '--memory-limit=2G', '--no-progress'];
const validation = ['composer', 'validation:check'];

export const taxonomyChecks = [
    ['python3', 'tools/occupations/build_branch_links.py', '--check'],
    ['python3', 'tools/occupations/branch_translations.py', '--check'],
    ['python3', 'tools/occupations/editorial_translations.py', '--check'],
];

export const gates = {
    environment: [[php, 'tools/execution/environment.php'], [process.execPath, '--version'], ['composer', '--version'], ['npm', '--version'], ['git', '--version']],
    architecture: [npm('check:architecture')],
    'static-analysis': [
        phpstan,
        npm('check:unused-files'),
        [process.execPath, '--test', 'tools/execution/doctor.test.mjs'],
        ['composer', 'check:restrictions'],
    ],
    php: [
        ['composer', 'validate', '--strict'],
        ['composer', 'check-platform-reqs', '--lock', '--no-dev'],
        [php, 'vendor/bin/pint', '--test'],
        validation,
        phpTest(),
    ],
    frontend: [npm('check:types'), npm('lint'), npm('check:format'), npm('audit:dependencies'), ['npm', 'test'], npm('build')],
    database: [
        [process.execPath, '--test', 'tools/testing/fixture.test.mjs'],
        phpTest('tests/Feature/Database', 'tests/Feature/MigrationTest.php', 'tests/Feature/Cabinets/CabinetMigrationDataTest.php'),
        ['python3', '-m', 'unittest', 'discover', '-s', 'tools/geography', '-p', 'test_*.py'],
        ['python3', 'tools/geography/verify.py'],
    ],
    taxonomy: [
        [php, 'artisan', 'taxonomy:discover', '--json'],
        [php, 'artisan', 'taxonomy:import-esco', '--dry-run'],
        ...taxonomyChecks,
        phpTest('tests/Feature/JobCategories'),
    ],
    seeders: [phpTest('tests/Feature/JobCategories/ProfessionalTaxonomyTest.php', 'tests/Feature/Database/SystemSeederTest.php', 'tests/Feature/Database/SystemDatasetStatusTest.php', 'tests/Feature/Settings/SystemDatasetSyncTest.php')],
    'platform-quality': [phpTest('tests/Feature/Settings/PlatformQualityTest.php'), [process.execPath, '--test', 'tools/execution/quality.test.mjs']],
    menus: [[process.execPath, 'tools/execution/navigation.mjs'], phpTest('tests/Feature/Settings/PublicHeaderOrderTest.php')],
    pages: [phpTest('tests/Feature/Settings/JobDetailSectionsTest.php', 'tests/Feature/Content/PublicRecoveryTest.php')],
    forms: [phpTest('tests/Feature/Settings/FormRegistryTest.php', 'tests/Feature/Settings/CandidateHeadlineSettingTest.php')],
    fields: [phpTest('tests/Feature/Settings/FormRegistryTest.php', '--filter=registered_field')],
    'design-system': [[php, 'tools/execution/platform-theme.php'], phpTest('tests/Feature/Settings/PlatformThemeTest.php', 'tests/Feature/Settings/PublicThemeConfigurationTest.php'), npm('check:input-actions')],
    api: [
        [php, 'tools/api/openapi.php', '--check'], npm('check:api-types'), [php, 'tools/perf/inventory.php', '--check'],
        phpTest('tests/Feature/Contracts', 'tests/Feature/VersionedApi', 'tests/Feature/Settings'),
    ],
    security: [
        ...audits,
        phpTest('tests/Feature/Identity/TwoFactorAuthenticationTest.php', 'tests/Feature/Cabinets/CabinetIsolationTest.php',
            'tests/Feature/Contracts/ApiProtectedDocumentContractTest.php', 'tests/Feature/ControllerRefactor/Leaf111/ApplicationUploadContractTest.php',
            'tests/Feature/Cabinets/Candidate/CareerWorkflowTest.php', 'tests/Feature/Cabinets/Employer/CompanyOperationsTest.php'),
    ],
    localization: [...enumChecks, ...translationChecks],
    design: [npm('check:styles'), npm('test:component')],
    browser: [npm('test:e2e')],
    compatibility: ['firefox', 'webkit', 'desktop', 'tablet', 'mobile'].map((projectName) =>
        npm('test:e2e', '--', 'tests/e2e/execution-smoke.spec.js', '--project=' + projectName, '--output=test-results/compatibility/' + projectName)),
    accessibility: [npm('test:a11y')],
    visual: [npm('test:visual', '--', '--reporter=line'), npm('check:responsive'), npm('check:visual-coverage')],
    'visual-routes': [npm('check:visual-coverage'), npm('check:visual-routes')],
    seo: [phpTest('tests/Feature/Seo', 'tests/Feature/Jobs/PublicSeoTest.php', 'tests/Feature/Jobs/JobPostingSeoTest.php',
        'tests/Feature/Jobs/PublicJobDiscoveryTest.php', 'tests/Feature/WebRoutesTest.php')],
    'structured-data': [phpTest('tests/Feature/Jobs/JobPostingSeoTest.php', 'tests/Feature/Seo/SeoPlatformTest.php')],
    performance: [phpTest('tests/Feature/ApiPerformance', 'tests/Feature/Performance'), npm('measure:browser'), npm('measure:lighthouse')],
    documentation: [npm('execution:inventory', '--', '--check'), npm('check:changelog'), [process.execPath, 'tools/execution/check-docs.mjs']],
    git: [[process.execPath, 'tools/execution/repository-policy.mjs'], ['git', 'diff', '--check'], ['git', 'diff', '--cached', '--check']],
    validation: [validation],
    enums: enumChecks,
    translations: translationChecks,
    dependencies: [['composer', 'validate', '--strict'], ['composer', 'check-platform-reqs', '--lock'], ['npm', 'ls', '--depth=0'], ...audits],
};

export const profiles = {
    quick: ['environment', 'architecture', 'documentation', 'git'],
    full: ['environment', 'frontend', 'architecture', 'static-analysis', 'php', 'database', 'seeders', 'taxonomy', 'platform-quality', 'menus', 'pages', 'forms', 'fields', 'api', 'security', 'localization', 'design-system', 'design', 'browser', 'compatibility', 'accessibility', 'visual', 'visual-routes', 'seo', 'structured-data', 'performance', 'documentation', 'git'],
};

function plan(names, catalog) {
    // В одиночном запуске validation:check по-прежнему проверяет PHPStan.
    const separateAnalysis = names.includes('static-analysis') && catalog['static-analysis'].includes(phpstan);
    return names.map(name => ({
        name,
        commands: catalog[name].map(command =>
            separateAnalysis && command === validation ? ['composer', 'validation:rules'] : command),
    }));
}

function displayCommand([program, ...args]) {
    // Пути интерпретаторов нужны только spawnSync. В план и отчёт записываем имена.
    const executable = program === process.execPath ? 'node' : program === php ? 'php' : program;
    return [executable, ...args];
}

function windowsPackageCli(program, args) {
    const directories = (process.env.PATH ?? '').split(delimiter).filter(Boolean);
    if (program === 'npm') directories.unshift(dirname(process.execPath));
    for (const directory of directories) {
        const script = program === 'npm' ? join(directory, 'node_modules/npm/bin/npm-cli.js') : join(directory, 'composer.phar');
        if (existsSync(script)) return [program === 'npm' ? process.execPath : php, script, ...args];
    }
    return [program, ...args];
}

function execute([program, ...args], { ci = false } = {}) {
    const npmPath = process.env.npm_execpath;
    const argv = program === 'npm' && npmPath ? [process.execPath, npmPath, ...args]
        : process.platform === 'win32' && ['npm', 'composer'].includes(program) ? windowsPackageCli(program, args)
            : process.platform === 'win32' && program === 'python3' ? ['python', ...args] : [program, ...args];
    const result = spawnSync(argv[0], argv.slice(1), {
        cwd: project, env: ci ? { ...process.env, CI: 'true', COMPOSER_NO_INTERACTION: '1' } : process.env,
        encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], timeout: 1_800_000, maxBuffer: 32 * 1024 * 1024,
    });
    if (result.stdout) process.stdout.write(result.stdout);
    if (result.stderr) process.stderr.write(result.stderr);
    return result;
}

export function selection(arguments_, catalog = gates, profile = 'full') {
    const names = arguments_.length ? [...new Set(arguments_)] : profiles[profile];
    const unknown = names.filter((name) => !Object.hasOwn(catalog, name));
    if (unknown.length) throw new RangeError('Неизвестная проверка. Список доступен через npm run quality -- --list.');
    return names;
}

const unknownCounts = { errors: null, warnings: null };
const count = value => Number.isSafeInteger(value) && value >= 0 ? value : null;
const sum = values => values.every(value => count(value) !== null)
    ? count(values.reduce((total, value) => total + value, 0)) : null;

function summaryCounts(summary) {
    let errors = summary.errors;
    if (summary.tool === 'phpunit') {
        const { failed = 0, errors: exceptions = 0, php_errors = 0 } = summary;
        if (summary.result === 'passed' || 'failed' in summary || 'errors' in summary || 'php_errors' in summary) {
            errors = sum([failed, exceptions, php_errors]);
        }
    } else if (summary.tool === 'pint') {
        if (['fail', 'failed'].includes(summary.result) && Array.isArray(summary.files)) errors = summary.files.length;
        if (['pass', 'passed'].includes(summary.result)) errors = 0;
    } else if (summary.tool === 'rector' && summary.totals) {
        errors = sum([summary.totals.errors, summary.totals.changed_files]);
    }
    return { errors: count(errors), warnings: count(summary.warnings) };
}

// Быстрый режим вызывает те же инструменты напрямую, передавая изменённые файлы.
const aliases = {
    'node_modules/eslint/bin/eslint.js': 'lint:js',
    'node_modules/stylelint/bin/stylelint.mjs': 'lint:styles',
    'node_modules/prettier/bin/prettier.cjs': 'check:format',
    'tools/architecture/check-database.php': 'check:eloquent',
    'test:tools': '--test',
};

function checkName([, tool, script]) {
    const key = tool === 'run' ? script : tool;
    return Object.hasOwn(aliases, key) ? aliases[key] : key;
}

function counts(tool, { stdout, stderr }) {
    const text = stripVTControlCharacters([stdout, stderr].join('\n'));
    // В отчёт попадают только числовые итоги. Подробности остаются в терминале.
    let summary;
    for (const [line] of text.matchAll(/^[ \t]*\{"tool":.*\}[ \t]*$/gmu)) {
        try { summary = JSON.parse(line); } catch { /* Неоконченная строка не даёт результата. */ }
    }
    if (summary) return summaryCounts(summary);

    if (['lint', 'lint:js', 'lint:styles', 'check:styles'].includes(tool)) {
        const matches = [...text.matchAll(/^[ \t]*[✖⚠×‼] \d+ problems? \((\d+) errors?, (\d+) warnings?\)[ \t]*$/gmu)];
        if (matches.length) return {
            errors: sum(matches.map(match => Number(match[1]))),
            warnings: sum(matches.map(match => Number(match[2]))),
        };
    }
    if (tool === 'check:types') {
        const diagnostics = text.match(/^(?:.+\(\d+,\d+\): )?error TS\d+:/gmu);
        if (diagnostics) return { errors: diagnostics.length, warnings: null };
    }
    let match;
    if (tool === 'check:unused-files') match = text.match(/^Unused files \((\d+)\)[ \t]*$/mu);
    if (tool === 'vendor/bin/phpstan') match = text.match(/^[ \t]*\[ERROR\] Found (\d+) errors?[ \t]*$/mu);
    if (tool === '--test') match = text.match(/^(?:#|ℹ) fail (\d+)[ \t]*$/mu);
    return match ? { errors: count(Number(match[1])), warnings: null } : unknownCounts;
}

const launchHints = {
    ENOENT: 'Команда не найдена. Проверьте PATH и установку зависимостей проекта.',
    EACCES: 'Проверьте права на запуск команды и доступ к каталогу проекта.',
    ETIMEDOUT: 'Время проверки истекло. Запустите команду отдельно и найдите самый долгий шаг.',
    ENOBUFS: 'Буфер вывода заполнен. Запустите проверку отдельно и изучите первые ошибки.',
};

function blockerCode([program, script], { error, signal, status, stdout, stderr }) {
    if (error || signal || !Number.isInteger(status)) {
        if (typeof error?.code === 'string' && Object.hasOwn(launchHints, error.code)) return error.code;
        if (typeof signal === 'string' && Object.hasOwn(constants.signals, signal)) return signal;
        return 'PROCESS_ERROR';
    }
    if (status === 127 && /(?:command )?not found\b/iu.test(stderr)) return 'ENOENT';
    if (status === 1 && program === 'php' && stdout?.toString().trim() === 'Could not open input file: ' + script) return 'ENOENT';
    if (status === 1 && program === 'node' && script?.startsWith('node_modules/')
        && stderr?.includes("Cannot find module '" + resolve(project, script) + "'")) return 'ENOENT';
    return null;
}

const hints = {
    'vendor/bin/phpstan': 'Сверьте тип в первой ошибке PHPStan с объявлением метода и данными модели.',
    'vendor/bin/pint': 'Исправьте стиль изменённых файлов через npm run doctor:fix. Сохраните применённые миграции без правок.',
    'vendor/bin/rector': 'Просмотрите предложения Rector и проверьте каждое изменение отдельным тестом.',
    'validation:check': 'Проверьте предложения Rector, диагностику PHPStan и соответствие правил формы серверу.',
    'validation:rules': 'Проверьте предложения Rector и соответствие правил формы серверу.',
    'check:restrictions': 'Проверьте указанное ограничение, права роли и доступность действия через штатный маршрут.',
    'check:types': 'Сверьте типы свойств Vue и ответы API. После изменения контракта обновите типы через npm run api:types.',
    'check:api-types': 'Сверьте маршруты с контрактом OpenAPI и обновите типы через npm run api:types.',
    'tools/occupations/editorial_translations.py': 'Сверьте состав переводов, выполните python3 tools/occupations/editorial_translations.py и проверьте изменения манифеста.',
    'tools/icons/generate.mjs': 'Сверьте названия иконок с локальным каталогом и обновите его через npm run icons:generate.',
    'tools/api/openapi.php': 'Сравните ответ ресурса с контрактом и обновите схему через php tools/api/openapi.php.',
    'tools/perf/inventory.php': 'Сверьте методы и маршруты, затем сохраните вывод php tools/perf/inventory.php в tools/perf/baselines/api-endpoints.json.',
    'tools/validation/client-rules.php': 'Сверьте правила Form Request и обновите клиент через php tools/validation/client-rules.php.',
    'enums:check': 'Проверьте значения перечислений и переводы, затем выполните composer enums:generate.',
    'check:visual-coverage': 'Сверьте изменённые маршруты и компоненты. Обновите реестры командой npm run execution:inventory.',
    'check:localization': 'Проверьте переводы и обновите сведения об использовании через node tools/localization/audit.mjs --write-usage.',
    'check:architecture': 'Проверьте границы модуля и повторите первую упавшую проверку архитектуры.',
    'check:eloquent': 'Проверьте указанный запрос и используйте модели и связи Eloquent.',
    'check:unused-files': 'Проверьте импорты и точки входа Knip, включая файлы, запускаемые из PHP.',
    'audit:dependencies': 'Сверьте отчёт Knip с импортами и скриптами в package.json.',
    lint: 'Исправьте замечания ESLint и Stylelint. Для изменённых файлов доступна команда npm run doctor:fix.',
    'lint:js': 'Проверьте замечания ESLint. Для изменённых файлов доступна команда npm run doctor:fix.',
    'lint:styles': 'Проверьте замечания Stylelint. Для изменённых файлов доступна команда npm run doctor:fix.',
    'check:format': 'Проверьте перечисленные файлы в Prettier и сравните изменения в Git.',
    'tools/testing/testing.mjs': 'Повторите упавший тест на новой фикстуре через composer test -- --filter с именем теста.',
    '--test': 'Повторите node --test для файла с первым упавшим тестом.',
    test: 'Повторите npm test -- с путём к упавшему тесту Vitest.',
    'test:e2e': 'Повторите сценарий через npm run test:e2e -- --isolate с путём к файлу.',
    build: 'Проверьте первый сбой Vite, путь импорта и регистр букв в имени файла.',
};

function guidance(tool, command, blocker) {
    if (blocker) return launchHints[blocker] ?? 'Процесс прерван. Проверьте условия запуска и доступную память.';
    if (tool === 'vendor/bin/phpstan' && command.includes('database/migrations')) {
        return 'Сверьте ошибки с историей миграций. Для изменений применённой схемы создайте новую миграцию.';
    }
    if ((tool === 'vendor/bin/pint' && !command.includes('--test'))
        || command.some(arg => ['--fix', '--fix=strict', '--write'].includes(arg))) {
        return 'Сверьте изменения в Git, исправьте оставшиеся замечания вручную и повторите npm run doctor.';
    }
    return Object.hasOwn(hints, tool) ? hints[tool] : 'Повторите проверку отдельно и устраните первую ошибку.';
}

export function verify(names, run = execute, report = console.log, options = {}) {
    const catalog = options.catalog ?? gates;
    let stopped = false;
    return plan(names, catalog).map(({ name, commands }) => {
        const checks = commands.map((argv) => {
            const command = displayCommand(argv);
            if (stopped) return { command, status: 'skipped', exitCode: null, startedAt: null, finishedAt: null, durationMs: null, errors: null, warnings: null, blocker: null };
            report('[' + name + '] ' + command.join(' '));
            const startedAt = new Date();
            const result = run(argv, options);
            const finishedAt = new Date();
            const blocker = blockerCode(command, result);
            const tool = checkName(command);
            const status = blocker ? 'blocked' : result.status === 0 ? 'passed' : 'failed';
            if (blocker) report(blocker);
            if (status === 'failed') report('Код завершения команды ' + result.status);
            if (status !== 'passed') report(guidance(tool, command, blocker));
            if (status !== 'passed' && options.stopOnFailure) stopped = true;
            const totals = blocker ? unknownCounts : counts(tool, result);
            const exitCode = Number.isInteger(result.status) ? result.status : null;
            return { command, status, exitCode, startedAt, finishedAt, durationMs: finishedAt - startedAt, ...totals, blocker };
        });
        const status = ['failed', 'blocked', 'skipped'].find((value) => checks.some((check) => check.status === value)) ?? 'passed';
        report(name + ' ' + status);
        if (!options.detailed) return { name, status };

        const executed = checks.filter(check => check.startedAt);
        const startedAt = executed[0]?.startedAt ?? null;
        const finishedAt = executed.at(-1)?.finishedAt ?? null;
        const exitCode = status === 'passed' ? 0 : checks.find(check => check.status === status)?.exitCode ?? null;
        const gate = {
            name, status, startedAt, finishedAt, durationMs: startedAt ? finishedAt - startedAt : null, exitCode,
            errors: sum(checks.map(check => check.errors)),
            warnings: sum(checks.map(check => check.warnings)),
            blockers: checks.flatMap(check => check.blocker ? [check.blocker] : []),
            checks,
        };
        options.onGate?.(gate);
        return gate;
    });
}

export function writeResult(path, content) {
    mkdirSync(dirname(path), { recursive: true });
    const temporary = path + '.' + randomUUID() + '.tmp';
    writeFileSync(temporary, JSON.stringify(content, null, 2) + '\n', { flag: 'wx', mode: 0o600 });
    try { linkSync(temporary, path); } finally { rmSync(temporary, { force: true }); }
}

function gitProvenance() {
    const [commit, worktree] = [['rev-parse', 'HEAD'], ['status', '--porcelain']].map((args) =>
        spawnSync('git', args, { cwd: project, encoding: 'utf8' }));
    const revision = commit.stdout?.trim();
    if (commit.status !== 0 || worktree.status !== 0 || !/^(?:[a-f0-9]{40}|[a-f0-9]{64})$/u.test(revision)) {
        throw new Error('Для выгрузки сводки требуется доступная ревизия Git.');
    }
    return { revision, dirty: worktree.stdout.trim().length > 0 };
}

export function runQuality(argv, { catalog = gates, preferred, context } = {}) {
    const { values, positionals } = parseArgs({ args: argv, allowPositionals: true, options: {
        list: { type: 'boolean' }, quick: { type: 'boolean' }, full: { type: 'boolean' }, strict: { type: 'boolean' }, ci: { type: 'boolean' },
        gate: { type: 'string', multiple: true }, 'dry-run': { type: 'boolean' }, 'stop-on-failure': { type: 'boolean' },
        'continue-on-failure': { type: 'boolean' }, report: { type: 'string' }, 'dashboard-report': { type: 'string' },
    } });
    if ((values.quick && values.full) || (values['stop-on-failure'] && values['continue-on-failure'])) throw new TypeError('Указаны конфликтующие режимы.');
    if (values.list) {
        console.log(Object.keys(catalog).join('\n'));
        return 0;
    }
    const profile = values.quick ? 'quick' : 'full';
    const names = selection([...(values.gate ?? []), ...positionals, ...(preferred ?? [])], catalog, profile);
    if (values['dry-run']) {
        const preview = plan(names, catalog).map(({ name, commands }) => ({ name, commands: commands.map(displayCommand) }));
        console.log(JSON.stringify({ profile, context, gates: preview }, null, 2));
        return 0;
    }
    const runId = new Date().toISOString().replaceAll(':', '-') + '-' + randomUUID();
    const output = resolve(project, values.report ?? join('test-results/execution', runId, 'result.json'));
    if (!output.endsWith('.json') || existsSync(output)) throw new TypeError('Отчёт требует нового пути с расширением .json.');
    const prefix = join(dirname(output), basename(output, '.json'));
    const dashboard = values['dashboard-report'] ? resolve(project, values['dashboard-report']) : null;
    if (dashboard && (!dashboard.endsWith('.json') || dashboard === output || dashboard.startsWith(prefix + '-') || existsSync(dashboard))) {
        throw new TypeError('Сводка для кабинета требует отдельного нового пути с расширением .json.');
    }
    const provenance = dashboard ? gitProvenance() : null;
    const run = { schema: 1, profile, context, ci: Boolean(values.ci), strict: Boolean(values.strict || values.ci), startedAt: new Date() };
    writeResult(prefix + '-start.json', run);
    const record = (gate) => {
        gate.checks.forEach((check, index) => {
            check.logFile = `${prefix}-${gate.name}-${index + 1}.json`;
            writeResult(check.logFile, check);
        });
        writeResult(`${prefix}-${gate.name}.json`, gate);
    };
    const results = verify(names, execute, console.log, { catalog, detailed: true, ci: values.ci, stopOnFailure: values['stop-on-failure'], onGate: record });
    const ok = results.every(({ status }) => status === 'passed' || (!values.strict && !values.ci && status === 'not_applicable'));
    const finishedAt = new Date();
    writeResult(output, { ...run, finishedAt, gates: results, exitCode: ok ? 0 : 1 });
    if (dashboard && provenance) {
        const current = gitProvenance();
        if (provenance.revision !== current.revision) throw new Error('Ревизия Git изменилась во время проверки. Обычный отчёт сохранён.');
        writeResult(dashboard, {
            schema: 1,
            checked_at: finishedAt.toISOString(),
            revision: provenance.revision,
            environment: values.ci ? 'ci' : 'local',
            worktree_dirty: provenance.dirty || current.dirty,
            gates: results.map(({ name, status }) => ({ code: name, status })),
        });
        console.log('Сводка для кабинета ' + dashboard);
    }
    console.log(JSON.stringify(results.map(({ name, status }) => ({ name, status }))));
    console.log('Отчёт ' + output);
    if (ok) console.log('QUALITY VERIFIED');
    return ok ? 0 : 1;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    try { process.exitCode = runQuality(process.argv.slice(2)); }
    catch (issue) {
        console.error(issue.code?.startsWith('ERR_PARSE_ARGS_')
            ? 'Проверьте параметры команды. Список проверок доступен через npm run quality -- --list.'
            : issue.message);
        process.exitCode = 2;
    }
}
