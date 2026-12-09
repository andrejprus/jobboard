// G5: the PHPUnit suite passes on PHP 8.6, executes every method in app/ and database/
// (100% method coverage measured by pcov in this very run), runs every PHP regression test
// named in .unlazy/bugs-php.json, executes every statement, and never touches the live SQLite database.
import fs from 'node:fs';
import path from 'node:path';
import { ROOT, assert, php86, assertPhp86, tmpDir, parseJunit, assertRegressionTests } from './lib.mjs';

const version = assertPhp86();
// Fingerprint the live database's application tables (not sessions/cache, which the running
// site writes on its own): a test run that touched the live DB would change these.
const liveDb = path.join(ROOT, 'database', 'database.sqlite');
function liveFingerprint() {
    const res = php86([path.join(ROOT, '.unlazy/checks/db-fingerprint.php'), liveDb]);
    assert(res.status === 0, `cannot read the live database: ${res.stderr}${res.stdout}`);
    return res.stdout.trim();
}
const dbBefore = liveFingerprint();
assert(JSON.parse(dbBefore).users !== '0:0', 'live database has no users; seed it before running this gate');

const out = tmpDir('phpunit');
const clover = path.join(out, 'clover.xml');
const junit = path.join(out, 'junit.xml');
const res = php86([
    '-d', 'extension=pcov', '-d', 'pcov.enabled=1', '-d', `pcov.directory=${ROOT}`, '-d', 'memory_limit=1G',
    'vendor/bin/phpunit', '--coverage-clover', clover, '--log-junit', junit, '--cache-directory', path.join(out, 'cache'),
]);
assert(res.status === 0, `phpunit exited ${res.status}\n${(res.stdout + res.stderr).slice(-4000)}`);
assert(fs.existsSync(clover) && fs.existsSync(junit), 'phpunit did not write coverage/junit reports');

const cases = parseJunit(fs.readFileSync(junit, 'utf8'));
assert(cases.length > 0, 'no test cases ran');
const failed = cases.filter((c) => c.failed);
const skipped = cases.filter((c) => c.skipped);
assert(failed.length === 0, `failed tests: ${failed.map((c) => `${c.classname}::${c.name}`).join(', ')}`);
assert(skipped.length === 0, `skipped tests: ${skipped.map((c) => c.name).join(', ')}`);

const xml = fs.readFileSync(clover, 'utf8');
const projectMetrics = [...xml.matchAll(/<metrics files="\d+"[^>]*>/g)].pop();
assert(projectMetrics, 'clover has no project metrics');
const metric = (name) => Number(new RegExp(`\\b${name}="(\\d+)"`).exec(projectMetrics[0])[1]);
const methods = metric('methods');
const covered = metric('coveredmethods');
const statements = metric('statements');
const coveredStatements = metric('coveredstatements');

// List each uncovered method with its file for a useful failure message.
const uncovered = [];
for (const file of xml.matchAll(/<file name="([^"]+)">([\s\S]*?)<\/file>/g)) {
    for (const line of file[2].matchAll(/<line num="(\d+)" type="method" name="([^"]+)"[^>]*count="0"/g)) {
        uncovered.push(`${path.relative(ROOT, file[1])}:${line[1]} ${line[2]}()`);
    }
}
const files = [...xml.matchAll(/<file name="([^"]+)">/g)].map((m) => path.relative(ROOT, m[1]));
for (const dir of ['app/', 'database/factories/', 'database/seeders/', 'database/migrations/']) {
    assert(files.some((f) => f.startsWith(dir)), `coverage report has no files from ${dir}; check phpunit.xml <source>`);
}
assert(methods > 50, `only ${methods} methods measured; coverage scope looks wrong`);
assert(covered === methods && uncovered.length === 0, `uncovered methods (${covered}/${methods}):\n${uncovered.join('\n')}`);
// Clover does not count methods of anonymous migration classes, so also require every statement
// (which includes each migration's up() and down() body) to have executed.
const partial = [];
for (const file of xml.matchAll(/<file name="([^"]+)">([\s\S]*?)<\/file>/g)) {
    const m = /<metrics [^>]*\bstatements="(\d+)" coveredstatements="(\d+)"/.exec(file[2]);
    if (m && m[1] !== m[2]) partial.push(`${path.relative(ROOT, file[1])} ${m[2]}/${m[1]}`);
}
assert(statements > 0 && coveredStatements === statements && partial.length === 0, `uncovered statements (${coveredStatements}/${statements}):\n${partial.join('\n')}`);

const regressions = assertRegressionTests(cases, 'php');

const dbAfter = liveFingerprint();
assert(dbBefore === dbAfter, `the test run modified the live database:\n${dbBefore}\n${dbAfter}`);

console.log(`PHP ${version}: ${cases.length} tests passed, methods ${covered}/${methods}, statements ${coveredStatements}/${statements}, ${files.length} files, ${regressions} regression entries`);
console.log('PHP TESTS OK');
