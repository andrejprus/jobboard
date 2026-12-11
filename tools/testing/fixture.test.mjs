import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';

const php = process.env.PHP_BIN || 'php';
const invoke = (...args) => spawnSync(php, ['artisan', ...args, '--no-ansi'], { encoding: 'utf8' });
const digest = file => createHash('sha256').update(readFileSync(file)).digest('hex');

test('prepares and verifies a fresh SQLite fixture independently of the workspace configuration', (t) => {
    const run = invoke('jobboard:testing:prepare', '--json');
    assert.equal(run.status, 0, run.stderr || run.stdout);
    const fixture = JSON.parse(run.stdout).fixture;
    t.after(() => rmSync(fixture, { recursive: true, force: true }));
    const verify = invoke('jobboard:testing:verify', '--fixture=' + fixture, '--json');
    assert.equal(verify.status, 0, verify.stderr || verify.stdout);
    assert.equal(JSON.parse(verify.stdout).integrity, 'ok');
    assert.equal(invoke('jobboard:testing:verify', '--fixture=' + tmpdir()).status, 2);
});

test('rejects a bootstrapped database, storage or cache that does not belong to the fixture', async (t) => {
    const { createFixture, fixtureEnvironment } = await import('./fixture.mjs');
    const fixture = createFixture('testing');
    const outside = mkdtempSync(join(tmpdir(), 'jobboard-config-mismatch-'));
    t.after(() => rmSync(fixture, { recursive: true, force: true }));
    t.after(() => rmSync(outside, { recursive: true, force: true }));
    const invalidDatabase = join(outside, 'standalone.sqlite');
    writeFileSync(invalidDatabase, 'sentinel');
    for (const overrides of [{ DB_DATABASE: invalidDatabase }, { LARAVEL_STORAGE_PATH: outside }, { CACHE_STORE: 'file' }]) {
        const result = spawnSync(php, ['tools/testing/verify-fixture.php', fixture, 'testing'], {
            env: { ...fixtureEnvironment(fixture, 'testing'), ...overrides }, encoding: 'utf8',
        });
        assert.equal(result.status, 1, result.stderr || result.stdout);
        assert.doesNotMatch(result.stdout + result.stderr, /sentinel|APP_KEY|DB_PASSWORD/);
    }
});

test('reports file-backed SQLite schema and data checks without changing the prepared fixture', (t) => {
    const prepared = invoke('jobboard:testing:prepare', '--json');
    assert.equal(prepared.status, 0, prepared.stderr || prepared.stdout);
    const { fixture } = JSON.parse(prepared.stdout);
    t.after(() => rmSync(fixture, { recursive: true, force: true }));
    const file = join(fixture, 'database.sqlite');
    const before = digest(file);
    const audit = (name) => {
        const cmd = invoke('jobboard:database:' + name, '--fixture=' + fixture, '--json');
        assert.equal(cmd.status, 0, cmd.stdout || cmd.stderr);
        return JSON.parse(cmd.stdout);
    };

    const relations = audit('relationships');
    assert.ok(relations.relationships.some(key => key.child === 'applications' && key.parent === 'job_listings'));
    const indexes = audit('indexes');
    assert.ok(indexes.indexes.some(index => index.table === 'applications' && index.unique));
    assert.ok(indexes.query_plan.indexes.some(step => step.table === 'applications'));
    assert.equal(indexes.query_plan.temporary_sort, false);
    const duplicates = audit('duplicates');
    assert.ok(duplicates.keys.some(key => key.table === 'applications' && key.duplicate_groups === 0));
    assert.deepEqual(audit('orphaned-records').violations, []);
    const enums = audit('enum-values');
    assert.ok(enums.checked_columns > 0);
    assert.deepEqual(enums.errors, []);
    assert.equal(invoke('jobboard:database:indexes', '--fixture=' + tmpdir()).status, 2);
    assert.equal(digest(file), before);

    // Introduce legacy inconsistency only in the disposable test fixture.
    const simulated = spawnSync(php, ['-r', String.raw`
        require 'vendor/autoload.php';
        $capsule = new Illuminate\Database\Capsule\Manager;
        $capsule->addConnection(['driver' => 'sqlite', 'database' => $argv[1], 'foreign_key_constraints' => false]);
        $capsule->bootEloquent();
        $member = new App\Models\CompanyTeams\CompanyMember;
        $capsule->getConnection()->getSchemaBuilder()->table($member->getTable(),
            fn (Illuminate\Database\Schema\Blueprint $table) => $table->dropUnique(['company_id', 'user_id']));
        $orphan = [
            'company_id' => App\Models\Companies\Company::query()->max('id') + 1,
            'user_id' => App\Models\Users\User::query()->max('id') + 1,
            'role' => 'viewer', 'permissions' => '[]', 'joined_at' => date('Y-m-d H:i:s'),
        ];
        $member->newQuery()->insert([$orphan, $orphan]);
    `, file], { encoding: 'utf8' });
    assert.equal(simulated.status, 0, simulated.stderr || simulated.stdout);
    const populated = digest(file);
    const retry = name => invoke('jobboard:database:' + name, '--fixture=' + fixture, '--json');
    const dupes = retry('duplicates');
    assert.equal(dupes.status, 1);
    assert.equal(JSON.parse(dupes.stdout).keys.find(key => key.table === 'company_members').duplicate_groups, 1);
    const orphans = retry('orphaned-records');
    assert.equal(orphans.status, 1);
    assert.ok(JSON.parse(orphans.stdout).violations.some(
        row => row.child === 'company_members' && row.parent === 'companies' && row.orphan_count === 2,
    ));
    assert.equal(digest(file), populated);
});

test('rejects an intact SQLite file before the fixture migrations have run', async (t) => {
    const { createFixture } = await import('./fixture.mjs');
    const fixture = createFixture('testing');
    t.after(() => rmSync(fixture, { recursive: true, force: true }));
    const result = invoke('jobboard:testing:verify', '--fixture=' + fixture, '--json');
    assert.equal(result.status, 1, result.stdout || result.stderr);
    assert.match(result.stdout + result.stderr, /миграции/);
});

test('reports an empty PHPUnit selection as a failed verification', () => {
    const result = spawnSync(process.execPath, [
        'tools/testing/testing.mjs', 'test', '--compact', '--filter=NoSuchJobBoardTest',
        'tests/Unit/BooleanSearchParseTest.php',
    ], { encoding: 'utf8' });
    assert.equal(result.status, 1, result.stdout || result.stderr);
    assert.doesNotMatch(result.stdout, /"result":"passed"/);
});
