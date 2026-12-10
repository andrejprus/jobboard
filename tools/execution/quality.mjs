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
    api: [
        [php, 'tools/api/openapi.php', '--check'], npm('check:api-types'), [php, 'tools/perf/inventory.php', '--check'],
        phpTest('tests/Feature/Contracts', 'tests/Feature/VersionedApi'),
    ],
    security: [
        ...audits,
        phpTest('tests/Feature/Identity/TwoFactorAuthenticationTest.php', 'tests/Feature/Cabinets/CabinetIsolationTest.php',
            'tests/Feature/Contracts/ApiProtectedDocumentContractTest.php', 'tests/Feature/ControllerRefactor/Leaf111/ApplicationUploadContractTest.php',
            'tests/Feature/Cabinets/Candidate/CareerWorkflowTest.php', 'tests/Feature/Cabinets/Employer/CompanyOperationsTest.php'),
    ],
    localization: [...enumChecks, ...translationChecks],
    design: [npm('build-storybook'), [process.execPath, 'tools/testing/check-storybook.mjs']],
    browser: [npm('test:e2e')],
    compatibility: ['firefox', 'webkit', 'desktop', 'tablet', 'mobile'].map((projectName) =>
        npm('test:e2e', '--', 'tests/e2e/execution-smoke.spec.js', '--project=' + projectName, '--output=test-results/compatibility/' + projectName)),
    accessibility: [npm('test:a11y')],
    visual: [npm('test:visual', '--', '--reporter=line')],
    performance: [phpTest('tests/Feature/ApiPerformance', 'tests/Feature/Performance'), npm('measure:browser'), npm('measure:lighthouse')],
    documentation: [npm('execution:inventory', '--', '--check'), npm('check:changelog'), [process.execPath, 'tools/execution/check-docs.mjs']],
    git: [['git', 'diff', '--check'], ['git', 'diff', '--cached', '--check']],
    validation: [['composer', 'validation:check']],
    enums: enumChecks,
    translations: translationChecks,
    dependencies: [['composer', 'validate', '--strict'], ['composer', 'check-platform-reqs', '--lock'], ['npm', 'ls', '--depth=0'], ...audits],
};

export const profiles = {
    quick: ['environment', 'architecture', 'documentation', 'git'],
    full: ['environment', 'frontend', 'architecture', 'php', 'database', 'api', 'security', 'localization', 'design', 'browser', 'compatibility', 'accessibility', 'visual', 'performance', 'documentation', 'git'],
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
    const resolveName = (name) => name === 'design-system' && !Object.hasOwn(catalog, name) ? 'design' : name;
    const names = arguments_.length ? [...new Set(arguments_.map(resolveName))] : profiles[profile];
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

export function runQuality(argv, { catalog = gates, preferred, context } = {}) {
    const { values, positionals } = parseArgs({ args: argv, allowPositionals: true, options: {
        list: { type: 'boolean' }, quick: { type: 'boolean' }, full: { type: 'boolean' }, strict: { type: 'boolean' }, ci: { type: 'boolean' },
        gate: { type: 'string', multiple: true }, 'dry-run': { type: 'boolean' }, 'stop-on-failure': { type: 'boolean' },
        'continue-on-failure': { type: 'boolean' }, report: { type: 'string' },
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
    writeResult(output, { ...run, finishedAt: new Date(), gates: results, exitCode: ok ? 0 : 1 });
    console.log(JSON.stringify(results.map(({ name, status }) => ({ name, status }))));
    console.log('Отчёт ' + output);
    if (ok) console.log('QUALITY VERIFIED');
    return ok ? 0 : 1;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    try { process.exitCode = runQuality(process.argv.slice(2)); }
    catch (issue) { console.error(issue.message); process.exitCode = 2; }
}
