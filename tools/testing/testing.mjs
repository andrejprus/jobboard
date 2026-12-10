import { spawnSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { fileURLToPath } from 'node:url';
import { createFixture, fixtureEnvironment, verifiedFixturePath } from './fixture.mjs';

const php = process.env.PHP_BIN || 'php';
const root = fileURLToPath(new URL('../../', import.meta.url));
const [operation, ...args] = process.argv.slice(2);
const databaseAudits = ['relationships', 'indexes', 'duplicates', 'enum-values', 'orphaned-records'];

function run(argv, environment, quiet = false) {
    const result = spawnSync(php, argv, { cwd: root, env: environment, encoding: 'utf8', stdio: quiet ? ['ignore', 'pipe', 'pipe'] : ['ignore', 'inherit', 'inherit'] });
    if (result.status !== 0) {
        if (quiet && result.stderr) process.stderr.write(result.stderr);
        if (quiet && result.stdout) process.stderr.write(result.stdout);
        throw new Error('Проверка тестовой фикстуры завершилась с кодом ' + (result.status ?? result.error?.code ?? 1) + '.');
    }
}

try {
    if (operation === 'test') {
        const fixture = createFixture('unit');
        try {
            const environment = fixtureEnvironment(fixture, 'unit');
            run(['tools/testing/verify-fixture.php', fixture, 'unit'], environment, true);
            run(['artisan', 'test', ...args], environment);
        } finally {
            rmSync(fixture, { recursive: true, force: true });
        }
    } else if (databaseAudits.includes(operation)) {
        const { values } = parseArgs({ args, options: { fixture: { type: 'string' }, json: { type: 'boolean' } } });
        const fixture = verifiedFixturePath(values.fixture);
        if (!fixture) throw new TypeError('Укажите каталог, созданный командой jobboard:testing:prepare.');

        const environment = fixtureEnvironment(fixture, 'testing');
        run(['tools/testing/verify-fixture.php', fixture, 'testing', '--schema'], environment, true);
        const database = join(fixture, 'database.sqlite');
        const audit = operation === 'enum-values' ? ['tools/enums/audit-sqlite.php', database] : ['tools/testing/database-audit.php', database, operation];
        const result = spawnSync(php, values.json ? [...audit, '--json'] : audit, { cwd: root, env: environment, stdio: 'inherit' });
        if (result.error) throw result.error;
        process.exitCode = result.status ?? 1;
    } else if (['prepare', 'verify'].includes(operation)) {
        const { values } = parseArgs({ args, options: { fixture: { type: 'string' }, json: { type: 'boolean' } } });
        const prepare = operation === 'prepare';
        if (prepare && values.fixture !== undefined) throw new TypeError('Подготовка создаёт новый каталог.');
        const fixture = prepare ? createFixture('testing') : verifiedFixturePath(values.fixture);
        if (!fixture) throw new TypeError('Укажите каталог, созданный командой jobboard:testing:prepare.');

        try {
            const environment = fixtureEnvironment(fixture, 'testing');
            const verify = ['tools/testing/verify-fixture.php', fixture, 'testing'];
            run(verify, environment, Boolean(values.json));
            if (prepare) {
                run(['artisan', 'migrate', '--env=testing', '--pretend', '--no-interaction'], environment, Boolean(values.json));
                run(verify, environment, true);
                run(['artisan', 'migrate', '--env=testing', '--no-interaction'], environment, Boolean(values.json));
            }
            run([...verify, '--integrity'], environment, true);
            if (values.json) console.log(JSON.stringify({ fixture, integrity: 'ok' }));
            else {
                run(['artisan', 'migrate:status', '--env=testing', '--no-ansi'], environment);
                console.log('TEST FIXTURE VERIFIED');
                console.log(fixture);
            }
        } catch (issue) {
            if (prepare) rmSync(fixture, { recursive: true, force: true });
            throw issue;
        }
    } else {
        throw new TypeError('Укажите prepare, verify или test.');
    }
} catch (issue) {
    console.error(issue.message);
    process.exitCode = issue instanceof TypeError ? 2 : 1;
}
