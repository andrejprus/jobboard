import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';

const php = process.env.PHP_BIN || 'php';
const phpTest = (...args) => [php, '-d', 'memory_limit=768M', 'artisan', 'test', '--compact', ...args];
const npm = (...args) => ['npm', 'run', ...args];
const project = fileURLToPath(new URL('../../', import.meta.url));

export const gates = {
    php: [
        ['composer', 'validate', '--strict'],
        ['composer', 'check-platform-reqs', '--lock', '--no-dev'],
        [php, 'vendor/bin/pint', '--test'],
        ['composer', 'validation:check'],
        phpTest(),
    ],
    frontend: [
        npm('check:types'),
        npm('lint'),
        npm('check:format'),
        npm('audit:dependencies'),
        ['npm', 'test'],
        npm('build'),
    ],
    architecture: [npm('check:architecture')],
    database: [
        phpTest('tests/Feature/Database', 'tests/Feature/MigrationTest.php'),
        ['python3', '-m', 'unittest', 'discover', '-s', 'tools/geography', '-p', 'test_*.py'],
        ['python3', 'tools/geography/verify.py'],
    ],
    api: [
        [php, 'tools/api/openapi.php', '--check'],
        npm('check:api-types'),
        [php, 'tools/perf/inventory.php', '--check'],
        phpTest('tests/Feature/Contracts', 'tests/Feature/VersionedApi'),
    ],
    security: [
        ['composer', 'audit', '--locked', '--abandoned=report', '--no-interaction'],
        ['npm', 'audit'],
        phpTest('tests/Feature/Identity/TwoFactorAuthenticationTest.php', 'tests/Feature/Cabinets/CabinetIsolationTest.php',
            'tests/Feature/Contracts/ApiProtectedDocumentContractTest.php', 'tests/Feature/ControllerRefactor/Leaf111/ApplicationUploadContractTest.php'),
    ],
    localization: [
        ['composer', 'enums:check'],
        [php, 'artisan', 'enums:check'],
        [php, 'artisan', 'translations:check', '--check-usage'],
    ],
    design: [
        npm('build-storybook'),
        [process.execPath, 'tools/testing/check-storybook.mjs'],
    ],
    browser: [npm('test:e2e')],
    accessibility: [
        npm('test:e2e', '--', 'tests/e2e/accessibility.spec.js', '--output=test-results/accessibility'),
        npm('test:visual', '--', '--reporter=line'),
    ],
    performance: [
        phpTest('tests/Feature/ApiPerformance', 'tests/Feature/Performance'),
        npm('measure:browser'),
    ],
    documentation: [
        npm('execution:inventory', '--', '--check'),
        npm('check:changelog'),
        [process.execPath, 'tools/execution/check-docs.mjs'],
    ],
};

function execute([program, ...arguments_]) {
    const npmPath = process.env.npm_execpath;
    if (program === 'npm' && npmPath) {
        return spawnSync(process.execPath, [npmPath, ...arguments_], { cwd: project, stdio: 'inherit' });
    }
    return spawnSync(program, arguments_, { cwd: project, stdio: 'inherit' });
}

export function selection(arguments_) {
    const names = arguments_.length ? [...new Set(arguments_)] : Object.keys(gates);
    const unknown = names.filter((name) => !Object.hasOwn(gates, name));
    if (unknown.length) throw new RangeError('Неизвестные проверки: ' + unknown.join(', '));
    return names;
}

export function verify(names, run = execute, report = console.log) {
    return names.map((name) => {
        let status = 'passed';
        for (const command of gates[name]) {
            report('[' + name + '] ' + command.join(' '));
            const result = run(command);
            if (result.error || result.signal || result.status === null) {
                if (status !== 'failed') status = 'blocked';
                report(String(result.error?.message ?? result.signal ?? 'Команда не завершилась.'));
            } else if (result.status !== 0) {
                status = 'failed';
                report('Код завершения команды ' + result.status);
            }
        }
        report(name + ' ' + status);
        return { name, status };
    });
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    try {
        const arguments_ = process.argv.slice(2);
        if (arguments_.length === 1 && arguments_[0] === '--list') {
            console.log(Object.keys(gates).join('\n'));
        } else {
            const results = verify(selection(arguments_));
            console.log(JSON.stringify(results));
            process.exitCode = results.every(({ status }) => status === 'passed') ? 0 : 1;
            if (process.exitCode === 0) console.log('QUALITY VERIFIED');
        }
    } catch (issue) {
        console.error(issue.message);
        process.exitCode = 2;
    }
}
