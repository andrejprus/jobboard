import { spawnSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { existsSync, linkSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { basename, delimiter, dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { parseArgs } from 'node:util';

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

export const gates = {
    environment: [[php, 'tools/execution/environment.php'], [process.execPath, '--version'], ['composer', '--version'], ['npm', '--version'], ['git', '--version']],
    architecture: [npm('check:architecture')],
    php: [
        ['composer', 'validate', '--strict'],
        ['composer', 'check-platform-reqs', '--lock', '--no-dev'],
        [php, 'vendor/bin/pint', '--test'],
        ['composer', 'validation:check'],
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
        ['python3', 'tools/occupations/build_branch_links.py', '--check'],
        ['python3', 'tools/occupations/branch_translations.py', '--check'],
        ['python3', 'tools/occupations/editorial_translations.py', '--check'],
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
    validation: [['composer', 'validation:check']],
    enums: enumChecks,
    translations: translationChecks,
    dependencies: [['composer', 'validate', '--strict'], ['composer', 'check-platform-reqs', '--lock'], ['npm', 'ls', '--depth=0'], ...audits],
};

export const profiles = {
    quick: ['environment', 'architecture', 'documentation', 'git'],
    full: ['environment', 'frontend', 'architecture', 'php', 'database', 'seeders', 'taxonomy', 'platform-quality', 'menus', 'pages', 'forms', 'fields', 'api', 'security', 'localization', 'design-system', 'design', 'browser', 'compatibility', 'accessibility', 'visual', 'visual-routes', 'seo', 'structured-data', 'performance', 'documentation', 'git'],
};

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
    if (unknown.length) throw new RangeError('Неизвестные проверки: ' + unknown.join(', '));
    return names;
}

function counts(stdout) {
    for (const line of (stdout ?? '').split(/\r?\n/u).reverse()) {
        if (!line.startsWith('{"tool":')) continue;
        try {
            const summary = JSON.parse(line);
            if (summary.tool === 'phpunit') {
                return { errors: Number(summary.failed ?? 0) + Number(summary.errors ?? 0), warnings: summary.warnings ?? null };
            }
            if (summary.tool === 'pint' && Array.isArray(summary.files)) {
                return { errors: summary.result === 'fail' ? summary.files.length : 0, warnings: null };
            }
            if (Number.isInteger(summary.errors)) return { errors: summary.errors, warnings: summary.warnings ?? null };
        } catch { /* Other output keeps unspecified counts. */ }
    }
    return { errors: null, warnings: null };
}

export function verify(names, run = execute, report = console.log, options = {}) {
    const catalog = options.catalog ?? gates;
    let stopped = false;
    return names.map((name) => {
        const checks = catalog[name].map((command) => {
            if (stopped) return { command, status: 'skipped', exitCode: null, startedAt: null, finishedAt: null, durationMs: null, errors: null, warnings: null, blocker: null };
            report('[' + name + '] ' + command.join(' '));
            const startedAt = new Date();
            const result = run(command, options);
            const finishedAt = new Date();
            const blocked = Boolean(result.error || result.signal || result.status === null || result.status === undefined);
            const status = blocked ? 'blocked' : result.status === 0 ? 'passed' : 'failed';
            const blocker = blocked ? String(result.error?.code ?? result.error?.message ?? result.signal ?? 'Команда не завершилась.') : null;
            if (blocker) report(blocker);
            if (status === 'failed') report('Код завершения команды ' + result.status);
            if (status !== 'passed' && options.stopOnFailure) stopped = true;
            return { command, status, exitCode: result.status ?? null, startedAt, finishedAt, durationMs: finishedAt - startedAt, ...counts(result.stdout), blocker };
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
            errors: checks.every(check => check.errors !== null) ? checks.reduce((sum, check) => sum + check.errors, 0) : null,
            warnings: checks.every(check => check.warnings !== null) ? checks.reduce((sum, check) => sum + check.warnings, 0) : null,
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
        console.log(JSON.stringify({ profile, context, gates: names.map(name => ({ name, commands: catalog[name] })) }, null, 2));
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
    catch (issue) { console.error(issue.message); process.exitCode = 2; }
}
