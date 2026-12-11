import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';

const php = process.env.PHP_BIN || 'php';
const artisan = (...args) => spawnSync(php, ['artisan', ...args, '--no-ansi'], { encoding: 'utf8' });

test('Artisan selects fixed checks and rejects invalid stage or mixed options', () => {
    const plan = artisan('jobboard:execution:run', '--stage=job-details', '--quick', '--dry-run');
    assert.equal(plan.status, 0, plan.stderr || plan.stdout);
    assert.match(plan.stdout, /JobDetailTest\.php/);
    assert.doesNotMatch(plan.stdout, /QUALITY VERIFIED/);
    assert.equal(artisan('jobboard:execution:run', '--stage=job-details;id', '--dry-run').status, 2);
    assert.equal(artisan('jobboard:check', '--full', '--quick').status, 2);
    assert.equal(artisan('jobboard:execution:run', '--task=JOB-001', '--stage=security', '--dry-run').status, 2);
    assert.equal(artisan('jobboard:api:benchmark', '--route=jobs.index;id', '--dry-run').status, 2);
    const benchmark = artisan('jobboard:api:benchmark', '--route=audience.public.jobs.show', '--iterations=10', '--dry-run');
    assert.equal(benchmark.status, 0, benchmark.stderr || benchmark.stdout);
    assert.match(benchmark.stdout, /--endpoint=jobs\.show/);
});

test('benchmark selects a bounded synthetic vacancy dataset size', () => {
    const command = ['jobboard:api:benchmark', '--route=audience.public.jobs.index', '--dry-run'];
    const standard = artisan(...command);
    assert.equal(standard.status, 0, standard.stderr || standard.stdout);
    assert.match(standard.stdout, /--job-scale=1/);
    const larger = artisan(...command, '--job-scale=2');
    assert.equal(larger.status, 0, larger.stderr || larger.stdout);
    assert.match(larger.stdout, /--job-scale=2/);
    assert.equal(artisan(...command, '--job-scale=3').status, 2);
});

test('platform and menu diagnostics select registered checks and real navigation entries', () => {
    const plan = artisan('jobboard:platform:audit', '--full', '--strict', '--dry-run');
    assert.equal(plan.status, 0, plan.stderr || plan.stdout);
    const names = JSON.parse(plan.stdout).gates.map(({ name }) => name);
    for (const name of ['menus', 'seeders', 'api', 'security', 'platform-acceptance']) assert.ok(names.includes(name), name);

    const menu = artisan('jobboard:menus:check', '--menu=admin', '--json');
    assert.equal(menu.status, 0, menu.stderr || menu.stdout);
    const [admin] = JSON.parse(menu.stdout);
    assert.equal(admin.menu, 'admin');
    assert.ok(admin.items > 0);
    assert.ok(admin.expected.permissions > 0);
    assert.deepEqual(admin.found, admin.expected);
    assert.equal(artisan('jobboard:menus:check', '--menu=unknown').status, 2);
});

test('platform coverage measures installed enum labels and factory files independently of route coverage', () => {
    const report = JSON.parse(readFileSync('tools/execution/inventories/PLATFORM_COVERAGE.json', 'utf8'));
    const locales = Object.keys(JSON.parse(readFileSync('database/data/system/locales.json', 'utf8')).locales).sort();
    const catalog = JSON.parse(artisan('enums:discover').stdout);
    const cases = Object.values(catalog.groups).flatMap(group => group.cases);
    const labels = cases.reduce((total, entry) => total + (entry.description_key ? 2 : 1), 0);
    assert.deepEqual(report.enumLocales.map(({ locale }) => locale), locales);
    assert.ok(report.enumLocales.every(({ expected, found, missing }) =>
        expected === labels + Object.keys(catalog.technical).length && found + missing.length === expected));
    const offers = report.modules.find(({ module }) => module === 'job-offers');
    assert.equal(offers.factories, 1);
    assert.ok(offers.enumCases > 0);
});

test('chooses executable tasks by priority and dependencies', async () => {
    const { nextTask } = await import('./tasks.mjs');
    const tasks = [
        { id: 'TEST-001', priority: 'P1', status: 'pending', dependencies: [] },
        { id: 'DB-003', priority: 'P0', status: 'blocked', dependencies: [] },
        { id: 'DB-002', priority: 'P0', status: 'pending', dependencies: ['DB-003'] },
        { id: 'SEC-001', priority: 'P0', status: 'testing', dependencies: [] },
    ];
    assert.equal(nextTask(tasks).id, 'SEC-001');
    assert.equal(nextTask(tasks.toReversed()).id, 'SEC-001');
    assert.equal(nextTask(tasks.slice(1, 3)), undefined);
});

test('candidate acceptance includes resume, privacy and recruitment checks', () => {
    const plan = artisan('jobboard:execution:run', '--task=CANDIDATE-001', '--full', '--dry-run');
    assert.equal(plan.status, 0, plan.stderr || plan.stdout);
    for (const input of [
        'ResumeManagerTest.php',
        'ApiProtectedDocumentContractTest.php',
        'OfferWorkflowTest.php',
        'candidate-profile-rich-text.spec.js',
        'candidate-lifecycle.spec.js',
        'resume-manager.spec.js',
        'interview-calendar.spec.js',
        'offers.spec.js',
    ]) {
        assert.ok(plan.stdout.includes(input), input);
    }
});

test('every allowlisted stage points to existing test inputs', async () => {
    const { stages } = await import('./stages.mjs');
    for (const [name, stage] of Object.entries(stages)) {
        assert.ok(stage.quick.length > 0, name);
        for (const command of stage.full) {
            for (const path of command.filter(argument => argument.startsWith('tests/'))) {
                assert.ok(existsSync(path), name + ': ' + path);
            }
        }
    }
});

test('writes a complete process report and does not store environment contents', (t) => {
    const dir = mkdtempSync(join(tmpdir(), 'jobboard-result-test-'));
    t.after(() => rmSync(dir, { recursive: true, force: true }));
    const report = join(dir, 'result.json');
    const run = artisan('jobboard:check', '--gate=environment', '--report=' + report);
    assert.equal(run.status, 0, run.stderr || run.stdout);
    const result = JSON.parse(readFileSync(report, 'utf8'));
    const gate = result.gates.find(({ name }) => name === 'environment');
    assert.equal(gate.status, 'passed');
    assert.deepEqual(JSON.parse(readFileSync(join(dir, 'result-environment.json'), 'utf8')), gate);
    assert.ok(Date.parse(JSON.parse(readFileSync(join(dir, 'result-start.json'), 'utf8')).startedAt) <= Date.parse(result.finishedAt));
    assert.ok(gate.checks.length >= 2);
    for (const check of gate.checks) {
        assert.equal(check.exitCode, 0);
        assert.ok(check.durationMs >= 0);
        assert.ok(Date.parse(check.startedAt) <= Date.parse(check.finishedAt));
        assert.equal(JSON.parse(readFileSync(check.logFile, 'utf8')).exitCode, 0);
    }
    assert.doesNotMatch(readFileSync(report, 'utf8'), /APP_KEY|DB_PASSWORD/);
});

test('resume includes verified gates from a run whose final report was not written', (t) => {
    const root = 'test-results/execution';
    mkdirSync(root, { recursive: true });
    const date = new Date().toISOString().replaceAll(':', '-');
    const directory = mkdtempSync(join(root, date + '-checkpoint-test-'));
    t.after(() => rmSync(directory, { recursive: true, force: true }));
    writeFileSync(join(directory, 'result-start.json'), JSON.stringify({ profile: 'quick', context: { stage: 'checkpoint-probe' } }));
    writeFileSync(join(directory, 'result-git.json'), JSON.stringify({ name: 'git', status: 'passed' }));

    const result = artisan('jobboard:execution:resume');
    assert.equal(result.status, 0, result.stderr || result.stdout);
    const partial = JSON.parse(result.stdout).recentChecks.find(check => check.context?.stage === 'checkpoint-probe');
    assert.equal(partial.exitCode, null);
    assert.deepEqual(partial.gates, [{ name: 'git', status: 'passed' }]);
});

test('execution report includes task attempts and preserves the registry decision', async (t) => {
    const { readTasks } = await import('./tasks.mjs');
    const registered = readTasks().find(({ id }) => id === 'JOB-001');
    const root = 'test-results/execution';
    mkdirSync(root, { recursive: true });
    const startedAt = new Date().toISOString();
    const directory = mkdtempSync(join(root, startedAt.replaceAll(':', '-') + '-attempt-test-'));
    t.after(() => rmSync(directory, { recursive: true, force: true }));
    writeFileSync(join(directory, 'result.json'), JSON.stringify({
        profile: 'full', context: { task: 'JOB-001', stage: 'job-details' },
        startedAt, finishedAt: startedAt, exitCode: 0, gates: [{ name: 'job-details', status: 'passed' }],
    }));

    const reportPath = join(directory, 'registry.json');
    const report = artisan('jobboard:execution:report', '--report=' + reportPath);
    assert.equal(report.status, 0, report.stderr || report.stdout);
    const parsed = JSON.parse(report.stdout);
    assert.deepEqual(parsed, JSON.parse(readFileSync(reportPath, 'utf8')));
    const task = parsed.tasks.find(({ id }) => id === 'JOB-001');
    assert.ok(task.attempts.some(attempt => attempt.finishedAt === startedAt && attempt.exitCode === 0));
    assert.ok(Date.parse(task.started_at) <= Date.parse(startedAt));
    assert.equal(task.completed_at, registered.completed_at);
    assert.equal(task.status, registered.status, 'passing checks must not change the stored status');
    assert.ok(task.affected_files.includes('JobShow.vue'));
    assert.ok(task.checks.full.length > 0);
});
