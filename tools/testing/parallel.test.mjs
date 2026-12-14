import assert from 'node:assert/strict';
import test from 'node:test';
import { distribute, runSuite } from './parallel.mjs';

const listing = (...cases) => 'PHPUnit\n\nAvailable tests:\n' + cases.map(name => ' - Tests\\' + name + '\n').join('');
const cases = ['Slow::a', 'Short::b', 'Short::c"dataset"', 'Shorter::d'];

test('uses current discovery for coverage and durations only for scheduling', () => {
    const plan = distribute(listing(...cases), 2, { 'Tests\\Slow::a': 12, 'Tests\\Gone::a': 99 });
    assert.deepEqual(plan.map(worker => worker.names), [['Tests\\Slow'], ['Tests\\Short', 'Tests\\Shorter']]);
    assert.deepEqual(plan.map(worker => worker.count), [1, 3]);
    assert.equal(distribute(listing(...cases), 8).length, 3);
    for (const jobs of [0, -1, 1.5, NaN]) assert.throws(() => distribute(listing(...cases), jobs));
    for (const text of ['', listing(), listing('Bad/regex::name'), listing('MissingMethod')]) {
        assert.throws(() => distribute(text, 1));
    }
});

test('each test runs exactly once, including data providers, and a failing worker fails the whole run', async () => {
    const attempts = [];
    let fail = true;
    const run = async (option, filter) => {
        if (!filter) return { stdout: listing(...cases) };
        const selection = cases.filter(name => new RegExp(filter.slice('--filter=/'.length, -1)).test('Tests\\' + name));
        if (option === '--list-tests') return { stdout: listing(...selection) };
        attempts.push(...selection);
        if (fail && selection.includes(cases[0])) throw new Error('test failed');
        return { stdout: JSON.stringify({ tool: 'phpunit', tests: selection.length }) };
    };
    assert.equal(await runSuite(2, run, () => {}, {}), 1);
    assert.deepEqual(attempts.sort(), [...cases].sort());
    fail = false;
    assert.equal(await runSuite(2, run, () => {}, {}), 0);
});

test('rejects ignored filters, missing tests and inconsistent counts', async () => {
    const run = async () => ({ stdout: listing(...cases) });
    assert.equal(await runSuite(2, run, () => {}, {}), 1);
    for (const changed of ['Example::other', 'Example::test"changed"']) {
        const renamed = async (option, filter) => ({ stdout: listing(filter ? changed : 'Example::test"planned"') });
        assert.equal(await runSuite(1, renamed, () => {}, {}), 1);
    }
    for (const count of [0, cases.length + 1]) {
        const short = async option => option === '--list-tests' ? run() : { stdout: JSON.stringify({ tool: 'phpunit', tests: count }) };
        assert.equal(await runSuite(1, short, () => {}, {}), 1);
    }
});
