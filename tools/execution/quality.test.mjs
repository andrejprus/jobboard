import assert from 'node:assert/strict';
import test from 'node:test';
import { gates, selection, verify } from './quality.mjs';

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
    assert.deepEqual(selection(['design-system', 'design']), ['design']);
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
