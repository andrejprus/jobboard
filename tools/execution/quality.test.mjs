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
    assert.equal(selection([]).length, 12);
    assert.deepEqual(selection(['api', 'api', 'php']), ['api', 'php']);
    assert.throws(() => selection(['not-a-gate']), RangeError);
});
