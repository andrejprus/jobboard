import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { gates, runQuality, selection, verify } from './quality.mjs';

test('marks failure and still executes independent groups', () => {
    const invoked = [];
    const result = verify(['api', 'architecture'], (command) => {
        invoked.push(command);
        return { status: invoked.length === 1 ? 1 : 0 };
    }, () => {});
    assert.deepEqual(invoked, [...gates.api, ...gates.architecture]);
    assert.deepEqual(result, [{ name: 'api', status: 'failed' }, { name: 'architecture', status: 'passed' }]);
});

test('reports an unavailable command separately from a test failure', () => {
    const result = verify(['architecture'], () => ({ status: null, error: new Error('ENOENT') }), () => {});
    assert.deepEqual(result, [{ name: 'architecture', status: 'blocked' }]);
});

test('selects only known gate names and rejects typos', () => {
    assert.deepEqual(selection([]).slice(-2), ["documentation", "git"]);
    assert.deepEqual(selection(['api', 'api', 'php']), ['api', 'php']);
    assert.deepEqual(selection(['design-system', 'design']), ['design-system', 'design']);
    assert.throws(() => selection(['not-a-gate']), RangeError);
});

test('stops cleanly and records skipped groups and commands', () => {
    const result = verify(['api', 'architecture'], () => ({ status: 1 }), () => {}, { detailed: true, stopOnFailure: true });
    assert.equal(result[0].status, 'failed');
    assert.equal(result[0].checks.at(-1).status, 'skipped');
    assert.equal(result[1].status, 'skipped');
    assert.equal(result[1].checks[0].exitCode, null);
    assert.equal(result[0].exitCode, 1);
    assert.equal(result[1].startedAt, null);
    assert.ok(result[0].finishedAt >= result[0].startedAt);
});

test('preserves reported PHPUnit failures and runtime errors', () => {
    const catalog = { php: [['phpunit']] };
    const [gate] = verify(['php'], () => ({
        status: 2,
        stdout: '{"tool":"phpunit","result":"failed","failed":2,"errors":1,"warnings":4}',
    }), () => {}, { catalog, detailed: true });

    assert.equal(gate.errors, 3);
    assert.equal(gate.warnings, 4);
});

test('exports gate outcomes and Git provenance without copying detailed output', () => {
    const directory = mkdtempSync(join(tmpdir(), 'jobboard-quality-report-'));
    try {
        const detail = join(directory, 'result.json');
        const dashboard = join(directory, 'dashboard.json');
        const options = { catalog: { git: [[process.execPath, '-e', 'console.log("fixture-only"); process.exitCode = 1']] } };
        const arguments_ = ['--gate=git', '--ci', '--report=' + detail, '--dashboard-report=' + dashboard];
        assert.equal(runQuality(arguments_, options), 1);

        const report = JSON.parse(readFileSync(dashboard, 'utf8'));
        assert.deepEqual(Object.keys(report), ['schema', 'checked_at', 'revision', 'environment', 'worktree_dirty', 'gates']);
        assert.equal(report.environment, 'ci');
        assert.equal(typeof report.worktree_dirty, 'boolean');
        assert.match(report.revision, /^(?:[a-f0-9]{40}|[a-f0-9]{64})$/u);
        assert.equal(new Date(report.checked_at).toISOString(), report.checked_at);
        assert.deepEqual(report.gates, [{ code: 'git', status: 'failed' }]);
        const secondDetail = join(directory, 'second.json');
        assert.throws(() => runQuality(['--gate=git', '--report=' + secondDetail, '--dashboard-report=' + dashboard], options), TypeError);
        assert.deepEqual(JSON.parse(readFileSync(dashboard, 'utf8')), report);
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
});
