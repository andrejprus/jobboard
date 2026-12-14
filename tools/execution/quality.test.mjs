import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { gates, npm, php, runQuality, selection, verify } from './quality.mjs';

function probe(command, result) {
    const messages = [];
    const catalog = { probe: [command] };
    const [gate] = verify(['probe'], () => result, message => messages.push(message), { catalog, detailed: true });
    return { gate, messages: messages.join('\n') };
}

test('runs static analysis in the full profile and keeps the fast profile focused', () => {
    assert.ok(selection([]).includes('static-analysis'));
    assert.ok(!selection([], gates, 'quick').includes('static-analysis'));
    assert.deepEqual(gates['static-analysis'], [
        [php, 'vendor/bin/phpstan', 'analyse', '--memory-limit=2G', '--no-progress'],
        npm('check:unused-files'),
        [process.execPath, '--test', 'tools/execution/doctor.test.mjs'],
        ['composer', 'check:restrictions'],
    ]);
    const { scripts } = JSON.parse(readFileSync('composer.json', 'utf8'));
    assert.ok(scripts['validation:check'].includes('@validation:rules'));
    assert.ok(scripts['validation:check'].some(script => script.includes('vendor/bin/phpstan analyse')));
    assert.ok(!scripts['validation:rules'].some(script => script.includes('vendor/bin/phpstan')));
    for (const required of ['rector process --dry-run', 'audit.php', 'client-rules.php --check', 'tests/Feature/Validation']) {
        assert.ok(scripts['validation:rules'].some(script => script.includes(required)), required);
    }
});

test('plans and runs PHPStan once without dropping validation rules or changing standalone PHP', () => {
    const commands = [];
    verify(['static-analysis', 'php'], command => {
        commands.push(command);
        return { status: 0 };
    }, () => {});
    assert.ok(commands.some(command => command[1] === 'validation:rules'));
    assert.equal(commands.filter(command => ['vendor/bin/phpstan', 'validation:check'].includes(command[1])).length, 1);
    const preview = spawnSync(process.execPath, ['tools/execution/quality.mjs', '--dry-run', 'static-analysis', 'php'], {
        encoding: 'utf8',
        env: { ...process.env, PHP_BIN: '/private-data/PHP CLI/php' },
    });
    assert.equal(preview.status, 0, preview.stderr);
    assert.doesNotMatch(preview.stdout, /private-data/u);
    const expected = commands.map(([program, ...args]) =>
        [program === php ? 'php' : program === process.execPath ? 'node' : program, ...args]);
    assert.deepEqual(JSON.parse(preview.stdout).gates.flatMap(gate => gate.commands), expected);
    const [standalone] = verify(['php'], () => ({ status: 0 }), () => {}, { detailed: true });
    assert.ok(standalone.checks.some(({ command }) => command[1] === 'validation:check'));
    const catalog = { ...gates, 'static-analysis': [npm('check:unused-files')] };
    const [, custom] = verify(['static-analysis', 'php'], () => ({ status: 0 }), () => {}, { catalog, detailed: true });
    assert.ok(custom.checks.some(({ command }) => command[1] === 'validation:check'));
});

test('a missing PHP_BIN blocks the actual process without exposing its private path', t => {
    const directory = mkdtempSync(join(tmpdir(), 'jobboard quality check '));
    t.after(() => rmSync(directory, { recursive: true, force: true }));
    const report = join(directory, 'quality report.json');
    const cli = spawnSync(process.execPath, [
        'tools/execution/quality.mjs', 'static-analysis', '--stop-on-failure', '--report=' + report,
    ], { encoding: 'utf8', env: { ...process.env, PHP_BIN: join(directory, 'private-data PHP', 'php') } });
    assert.equal(cli.status, 1, cli.stderr);
    const json = readFileSync(report, 'utf8');
    assert.doesNotMatch(cli.stdout + cli.stderr + json, /private-data|QUALITY VERIFIED/u);
    const [gate] = JSON.parse(json).gates;
    assert.equal(gate.status, 'blocked');
    assert.deepEqual(gate.blockers, ['ENOENT']);
    assert.equal(gate.checks[0].command[0], 'php');
    assert.ok(gate.checks.slice(1).every(check => check.status === 'skipped'));
});

test('uses tool-specific summaries, strips terminal formatting and gives local actions on failure', () => {
    for (const [command, output, errors, warnings, hint] of [
        [npm('lint'), '\x1b[31m✖ 3 problems (1 error, 2 warnings)\x1b[0m', 1, 2, /doctor:fix/u],
        [npm('lint:styles'), '× 1 problem (1 error, 0 warnings)', 1, 0, /Stylelint/u],
        [npm('check:types'), 'file.vue(4,2): error TS2345: text\nerror TS5000: text', 2, null, /тип/u],
        [npm('check:unused-files'), 'Unused files (3)\r\nprivate/file.php', 3, null, /Knip/u],
        [[php, 'vendor/bin/phpstan'], '[ERROR] Found 6 errors', 6, null, /PHPStan/u],
        [[php, 'vendor/bin/pint', '--test'], '{"tool":"pint","result":"fail","files":[{"path":"private/file"}]}', 1, null, /миграции/u],
        [['composer', 'validation:rules'], '{"tool":"rector","result":"failed","totals":{"changed_files":2,"errors":1}}', 3, null, /Rector/u],
        [[process.execPath, '--test'], '# tests 6\n# fail 4', 4, null, /node --test/u],
    ]) {
        const { gate, messages } = probe(command, { status: 1, stderr: output });
        assert.equal(gate.errors, errors, command.join(' '));
        assert.equal(gate.warnings, warnings);
        assert.match(messages, hint);
        assert.equal(gate.status, 'failed');
        assert.doesNotMatch(JSON.stringify(gate) + messages, /private\/file/u);
    }
});

test('doctor reads direct commands and distinguishes a failed fix from a failed check', () => {
    const js = [process.execPath, 'node_modules/eslint/bin/eslint.js'];
    const output = { status: 1, stdout: '✖ 2 problems (2 errors, 0 warnings)' };
    const lint = probe(js, output);
    assert.equal(lint.gate.errors, 2);
    assert.match(lint.messages, /ESLint/u);
    const fix = probe([...js, '--fix'], output);
    assert.equal(fix.gate.errors, 2);
    assert.doesNotMatch(fix.messages, /doctor:fix/u);
    assert.match(fix.messages, /вручную/u);
    const pint = probe([php, 'vendor/bin/pint', '--test'], { status: 0, stdout: '{"tool":"pint","result":"passed"}' });
    assert.equal(pint.gate.errors, 0);
    const missing = probe([php, 'vendor/bin/phpstan'], { status: 1, stdout: 'Could not open input file: vendor/bin/phpstan' });
    assert.equal(missing.gate.status, 'blocked');
    assert.deepEqual(missing.gate.blockers, ['ENOENT']);
});

test('never copies free-form errors or unsafe numbers into counts or advice', () => {
    for (const stdout of [
        '{"tool":"phpunit","errors":"5","warnings":"private-data"}',
        '{"tool":"phpstan","errors":-1,"warnings":{"secret":"private-data"}}',
        '{"tool":"phpunit","failed":9007199254740991,"errors":1}',
        '{"tool":"phpstan","errors":2.5,"warnings":-1}',
        '{"tool":"phpstan","errors":',
        '{"tool":"phpunit","raw":["private-data"]}',
        '{"tool":"pint","files":[]}',
        '✖ 3 problems (1 error, 2 warnings)',
    ]) {
        const { gate, messages } = probe(['phpunit'], { status: 1, stdout });
        assert.equal(gate.errors, null, stdout);
        assert.equal(gate.warnings, null);
        assert.doesNotMatch(JSON.stringify(gate) + messages, /private-data/u);
    }
});

test('distinguishes launch errors, timeouts and missing nested tools from findings', () => {
    for (const [result, code, hint] of [
        [{ status: null, error: { code: 'ENOENT', message: '/private-data' } }, 'ENOENT', /PATH/u],
        [{ status: null, error: { code: 'ETIMEDOUT' }, signal: 'SIGTERM' }, 'ETIMEDOUT', /врем/iu],
        [{ status: null, signal: 'SIGTERM' }, 'SIGTERM', /процесс/iu],
        [{ status: 127, stderr: 'sh: eslint: command not found' }, 'ENOENT', /PATH/u],
        [{ status: null, error: new Error('/private-data') }, null, /запуск/iu],
        [{ status: null, error: { code: 'private-data' }, signal: 'SIGPRIVATE' }, 'PROCESS_ERROR', /запуск/iu],
    ]) {
        const { gate, messages } = probe(npm('lint'), { ...result, stdout: '✖ 1 problem (1 error, 0 warnings)' });
        assert.equal(gate.status, 'blocked');
        assert.ok(gate.blockers[0]);
        if (code) assert.equal(gate.blockers[0], code);
        assert.equal(gate.errors, null);
        assert.match(messages, hint);
        assert.doesNotMatch(JSON.stringify(gate) + messages, /private-data|doctor:fix/u);
    }
    const { gate, messages } = probe(npm('lint'), { status: 0, stdout: '✖ 1 problem (0 errors, 1 warning)' });
    assert.equal(gate.status, 'passed');
    assert.equal(gate.warnings, 1);
    assert.doesNotMatch(messages, /doctor:fix/u);
});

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
    const invalid = spawnSync(process.execPath, ['tools/execution/quality.mjs', '--private-data'], { encoding: 'utf8' });
    assert.equal(invalid.status, 2);
    assert.doesNotMatch(invalid.stderr, /private-data/u);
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
        // Exercise the real failing command without interleaving its diagnostics with the parent run.
        const fixture = spawnSync(process.execPath, ['--input-type=module', '-e', [
            "import { runQuality } from './tools/execution/quality.mjs';",
            'const [args, options] = JSON.parse(process.argv[1]);',
            'process.exitCode = runQuality(args, options);',
        ].join('\n'), JSON.stringify([arguments_, options])], { encoding: 'utf8' });
        assert.equal(fixture.status, 1, fixture.stderr);
        assert.match(fixture.stdout, /git failed/u);
        assert.match(fixture.stdout, /fixture-only/u);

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
