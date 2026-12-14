import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, rmSync, symlinkSync, writeFileSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { changes, checks, doctor, regularFile } from './doctor.mjs';
import { php, project } from './quality.mjs';

const present = () => true;
test('collects staged, unstaged, deleted and new paths once and keeps spaces intact', () => {
    const calls = [];
    const diff = changes((...args) => {
        calls.push(args);
        if (args.includes('--cached')) return ['app/User.php'];
        if (args[0] === 'ls-files') return ['tests/js/a file.js'];
        return ['app/User.php', 'resources/js/deleted.ts'];
    });
    assert.equal(calls.length, 3);
    assert.ok(calls.at(-1).includes('--exclude-standard'));
    const plan = checks({ ...diff, fix: true }, file => !file.endsWith('deleted.ts'));
    assert.equal(plan.fix.length, 1);
    assert.equal(plan.fix[0].at(-1), 'tests/js/a file.js');
    assert.equal(plan.pint[0].at(-1), 'app/User.php');
    assert.ok(plan.types && plan.phpstan);
    assert.ok(!JSON.stringify(plan).includes('deleted.ts'));
});

test('limits fixes to writable sources, protecting generated code, staged files and migrations', () => {
    const files = ['database/migrations/change.php', 'resources/js/generated/api.ts', 'app/Changed.php',
        'tools/deployment/template.php', 'resources/scss/layout.scss', 'tests/e2e/page.spec.js', 'app/Partial.php'];
    const plan = checks({ files, fix: true, staged: new Set(['app/Partial.php']) }, present);
    assert.deepEqual(plan.fix.map(args => args.at(-1)).sort(), ['app/Changed.php', 'resources/scss/layout.scss', 'tests/e2e/page.spec.js']);
    assert.ok(plan.migrations.flat().includes(files[0]));
    assert.ok(plan.eloquent.flat().includes(files[0]));
    assert.ok(plan.lint.flat().includes(files[1]));
    assert.ok(!checks({ files }, present).fix);
    assert.throws(() => checks({ all: true, fix: true }));
});

test('rejects directories, glob expansion, options, linked paths and traversal before writing', t => {
    const root = mkdtempSync(join(tmpdir(), 'jobboard lint '));
    t.after(() => rmSync(root, { recursive: true, force: true }));
    writeFileSync(join(root, 'a.js'), 'const a = 1;');
    symlinkSync('a.js', join(root, 'b.js'));
    assert.equal(regularFile('a.js', root), true);
    assert.equal(regularFile('absent.js', root), false);
    for (const file of ['../lib', '/etc', 'C:/temp/file.js', 'b.js', 'a*.js', '[ab].js', 'a?.js', '--fix', 'x\ny.js']) {
        assert.throws(() => regularFile(file, root));
    }
});

test('checks every item across batches and refreshes the complete lint set on config changes', () => {
    const files = Array.from({ length: 1700 }, (_, i) => 'tests/js/file name ' + i + '.js');
    const { lint } = checks({ files }, present);
    assert.ok(lint.length > 1);
    assert.deepEqual(lint.flatMap(command => command.slice(command.indexOf('--') + 1)), files);
    const config = checks({ files: ['eslint.config.js'] }, present);
    assert.ok(config.lint.flat().includes('lint'));
    assert.ok(config.imports);
});

test('does not execute commands in plan mode, rejects invalid flags and propagates failures', () => {
    const logs = [];
    const read = () => ({ files: [] });
    const commands = [];
    const run = command => {
        commands.push(command);
        return { status: commands.length === 1 ? 1 : 0 };
    };
    const options = { read, run, log: message => logs.push(message) };
    assert.equal(doctor(['--plan', '--all'], options), 0);
    assert.equal(commands.length, 0);
    assert.throws(() => doctor(['--fix-all'], options));
    assert.equal(doctor([], options), 1);
    assert.ok(commands.length > 1);
    assert.equal(doctor([], options), 0);
});

test('real Pint control detects, corrects and rechecks only a new fixture with spaces in its name', t => {
    const root = mkdtempSync(join(tmpdir(), 'jobboard pint '));
    t.after(() => rmSync(root, { recursive: true, force: true }));
    const name = 'tests/Example.php';
    const file = join(root, 'Broken file.php');
    writeFileSync(file, '<?php\nfunction foo(  ){return  4;}\n');
    const { fix, pint } = checks({ fix: true, files: [name] }, present);
    const apply = ([program, ...args]) => spawnSync(program, [...args.slice(0, -1), file], { cwd: project, encoding: 'utf8' });
    const initial = apply(pint[0]);
    assert.notEqual(initial.status, 0);
    assert.match(initial.stdout, /Broken file/u);
    assert.equal(apply(fix[0]).status, 0);
    assert.match(readFileSync(file, 'utf8'), /return 4;/u);
    assert.equal(apply(pint[0]).status, 0);
});

test('the PHP scanner accepts an explicit project file and refuses an empty selector', () => {
    const scan = (...args) => spawnSync(php, ['tools/architecture/check-database.php', 'eloquent', '--', ...args], { cwd: project, encoding: 'utf8' });
    assert.equal(scan().status, 2);
    const missing = scan('app/NonExistingFile8901.php');
    assert.equal(missing.status, 2);
    assert.match(missing.stderr, /Неизвестный путь/u);
    assert.doesNotMatch(missing.stderr, /Fatal error|Stack trace|NonExistingFile/u);
    assert.match(scan('tools/architecture/check-database.php').stdout, /Database architecture passed/u);
});

test('protects arguments in CLI diagnostics and prints help without reading the worktree', () => {
    const result = spawnSync(process.execPath, ['tools/execution/doctor.mjs', '--unknown-sensitive-input'], { cwd: project, encoding: 'utf8' });
    assert.equal(result.status, 2);
    assert.doesNotMatch(result.stderr, /sensitive-input/u);
    assert.match(result.stderr, /--help/u);
    assert.equal(doctor(['-h'], { read: assert.fail, run: assert.fail, log: () => {} }), 0);
});

test('scopes formatting to changed sources and checks all outputs after generator changes', () => {
    const target = 'tools/api/check-mode.php';
    const small = checks({ files: ['composer.json', target] }, present);
    assert.ok(small.pint[0].includes(target));
    assert.ok(small.enums && small.api && small.validation && small.composer);
    const full = checks({ all: true }, present);
    assert.ok(!full.pint[0].includes(target));
    assert.deepEqual(full.eloquent, [['composer', 'check:eloquent']]);
    assert.ok(full.migrations[0].includes('database/migrations'));
    assert.equal(full.fix, undefined);
});

test('checks icons in Vue and detects drifting taxonomy, localisation and journal files', () => {
    const plan = checks({ files: [
        'resources/js/components/Field.vue', 'database/data/occupations/translations/fr/desc-isco.tsv',
        'resources/js/modules/public/content/changelog.mobile.lt.json',
    ] }, present);
    assert.ok(plan.icons.flat().includes('tests/Feature/Icons/LucideCatalogTest.php'));
    assert.ok(plan.taxonomy.flat().includes('tools/occupations/editorial_translations.py'));
    assert.ok(plan.taxonomy.every(command => command.includes('--check')));
    assert.ok(plan.journal.flat().includes('check:changelog'));
});

test('protects generated icon references and checks isolated edits to generated outputs against their sources', () => {
    for (const [file, gate] of [
        ['database/data/icons/reference-categories.php', 'icons'],
        ['resources/js/components/icons/codes.generated.json', 'icons'],
        ['resources/js/generated/validation/loadRouteFieldRules.ts', 'validation'],
        ['resources/js/generated/apiRoutes.ts', 'api'],
        ['resources/js/generated/apiRoutes/public.ts', 'api'],
        ['resources/js/generated/pagePaths.ts', 'api'],
        ['resources/js/types/openapi.generated.ts', 'api'],
    ]) {
        const plan = checks({ fix: true, files: [file] }, present);
        assert.equal(plan.fix, undefined, file);
        assert.ok(plan[gate], file);
    }
});

test('real ESLint and Stylelint fixes correct configured rules and pass on recheck', () => {
    for (const [file, input] of [
        ['tests/js/control.js', 'export function enabled(input) { if (!!input) return true; return false; }'],
        ['resources/scss/control.scss', '.control { display: block; display: block; }'],
    ]) {
        const { fix, lint } = checks({ files: [file], fix: true }, present);
        const js = file.endsWith('.js');
        const apply = ([program, ...args], text) => {
            const flags = args.slice(0, args.indexOf('--')).filter(arg => !['--cache', '--cache-strategy', 'content'].includes(arg));
            const options = flags.map(flag => flag === '--fix' ? '--fix-dry-run' : flag);
            return spawnSync(program, [...options, '--stdin', '--stdin-filename', file, ...(js ? ['--format', 'json'] : [])],
                { cwd: project, encoding: 'utf8', input: text });
        };
        assert.notEqual(apply(lint[0], input).status, 0);
        const fixed = apply(fix[0], input);
        assert.equal(fixed.status, 0, fixed.stderr);
        const output = js ? JSON.parse(fixed.stdout)[0].output : fixed.stdout;
        if (js) assert.match(output, /if \(input\)/u);
        else assert.equal(output.match(/display/gu)?.length, 1);
        assert.equal(apply(lint[0], output).status, 0);
    }
});
