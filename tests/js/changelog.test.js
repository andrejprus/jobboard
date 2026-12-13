// @vitest-environment node

import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { devNull, tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

const hooks = fileURLToPath(new URL('../../.githooks/', import.meta.url));
const checker = fileURLToPath(new URL('../../tools/changelog/check.mjs', import.meta.url));
const catalog = 'resources/js/localization/fixed/changelog.lt.json';
const journal = 'resources/js/modules/public/content/changelog.lt.json';
const mobile = 'resources/js/modules/public/content/changelog.mobile.lt.json';
const first = { id: 'first-release', icon: 'website', text: 'Sukurta pirmoji svetainės versija.' };
const latest = { id: 'search-improved', icon: 'search', text: 'Darbo skelbimų paieška tapo patogesnė.' };
const app = { id: 'app-release', icon: 'smartphone', text: 'Programėlę galite įdiegti telefone.' };
const update = { id: 'app-update', icon: 'smartphone', text: 'Atnaujinkite programėlę į 1.4 versiją.' };
const day = (date, ...changes) => ({ date, sections: { website: changes } });
const mobileDay = (date, ...changes) => ({ date, sections: { mobile: changes } });

let fixture;

// Never inherit a caller's repository, index or automatic release settings.
const env = {
    ...Object.fromEntries(Object.entries(process.env).filter(([key]) => !key.startsWith('GIT_'))),
    GIT_CONFIG_NOSYSTEM: '1',
    GIT_CONFIG_GLOBAL: devNull,
};

function git(...args) {
    return execFileSync('git', args, { cwd: fixture, encoding: 'utf8', env });
}

function write(file, value) {
    const destination = path.join(fixture, file);
    mkdirSync(path.dirname(destination), { recursive: true });
    writeFileSync(destination, JSON.stringify(value));
}

function commit() {
    const { status, stderr } = spawnSync('git', ['commit', '-qm', 'Fixture change'], { cwd: fixture, encoding: 'utf8', env });
    return { status, stderr };
}

function check(...options) {
    return spawnSync(process.execPath, [checker, ...options], { cwd: fixture, encoding: 'utf8', env });
}

beforeEach(() => {
    fixture = mkdtempSync(path.join(tmpdir(), 'jobboard-changelog-'));
    git('init', '-q', '-b', 'main');
    write('package.json', { name: 'jobboard-hook-fixture', private: true });
    write('package-lock.json', { lockfileVersion: 3, packages: {} });
    write('README.md', 'Pradinė versija.');
    git('config', 'user.name', 'JobBoard fixture');
    git('config', 'user.email', 'fixture@example.test');
    git('config', 'commit.gpgsign', 'false');
    write('resources/js/components/icons/codes.generated.json', { website: 'lucide:globe', search: 'lucide:search', smartphone: 'lucide:smartphone' });
    write(catalog, { sections: { website: 'Svetainė ir paieška', mobile: 'Mobilioji programėlė' } });
    write(journal, [day('2026-12-09', first)]);
    write(mobile, [mobileDay('2026-12-09', app)]);
    git('add', '.');
    git('-c', 'core.hooksPath=' + path.join(fixture, 'disabled-hooks'), 'commit', '-qm', 'Fixture baseline');
    git('config', 'core.hooksPath', hooks);
});

afterEach(() => {
    rmSync(fixture, { recursive: true, force: true });
});

describe('mandatory changelog', () => {
    it('accepts an Android-only entry with README in the index, regardless of unstaged edits', () => {
        expect(check().status).toBe(0);
        write(mobile, [mobileDay('2026-12-09', app, update)]);
        git('add', mobile);
        expect(check('--staged')).toMatchObject({ status: 1, stderr: expect.stringContaining('README.md') });
        write('README.md', 'Atnaujinta.');
        git('add', 'README.md');
        write(mobile, [day('2026-12-09', app)]);
        expect(check().status).toBe(1);
        expect(commit().status).toBe(0);
    });

    it('requires both indexed files even if the working tree is valid', () => {
        git('rm', '--cached', '-q', mobile);
        write(journal, [day('2026-12-09', first, latest)]);
        write('README.md', 'Atnaujinta.');
        git('add', journal, 'README.md');
        expect(check().status).toBe(0);
        expect(check('--staged')).toMatchObject({ status: 1, stderr: expect.stringContaining(mobile) });
    });

    it('does not count removing README as a documentation update', () => {
        write(mobile, [mobileDay('2026-12-09', app, update)]);
        git('add', mobile);
        git('rm', '-q', 'README.md');
        expect(check('--staged')).toMatchObject({ status: 1, stderr: expect.stringContaining('README.md') });
    });

    it('does not count moving an existing entry from the original single journal as new', () => {
        git('rm', '-q', mobile);
        write(journal, [day('2026-12-09', first, app)]);
        git('add', journal);
        git('-c', 'core.hooksPath=' + path.join(fixture, 'disabled-hooks'), 'commit', '-qm', 'Fixture single journal');
        write(journal, [day('2026-12-09', first)]);
        write(mobile, [mobileDay('2026-12-09', app)]);
        write('README.md', 'Atnaujinta.');
        git('add', journal, mobile, 'README.md');
        expect(check('--staged')).toMatchObject({ status: 1, stderr: expect.stringContaining('добавьте новую запись') });
        write(mobile, [mobileDay('2026-12-09', app, update)]);
        git('add', mobile);
        expect(check('--staged').status).toBe(0);
    });

    it('compares new website entries with the prior Android journal too', () => {
        write(journal, [day('2026-12-09', app)]);
        write(mobile, [mobileDay('2026-12-09', first)]);
        write('README.md', 'Atnaujinta.');
        git('add', journal, mobile, 'README.md');
        expect(check().status).toBe(0);
        expect(check('--staged')).toMatchObject({ status: 1, stderr: expect.stringContaining('добавьте новую запись') });
    });

    it.each([
        ['mobile section on the site', journal, mobileDay('2026-12-10', latest), 'раздел'],
        ['website section in the app', mobile, day('2026-12-10', latest), 'раздел'],
        ['shared identifier', mobile, mobileDay('2026-12-10', { ...update, id: first.id }), 'повторяется'],
        ['shared normalized text', mobile, mobileDay('2026-12-10', { ...update, text: first.text.normalize('NFD').replace(' ', '  ') }), 'повторяется'],
        ['invalid app icon', mobile, mobileDay('2026-12-10', { ...update, icon: 'unknown' }), 'пиктограммы'],
    ])('rejects %s in both working and staged files', (_case, file, entry, reason) => {
        write(file, [entry]);
        git('add', file);
        const failure = { status: 1, stderr: expect.stringContaining(reason) };
        expect(check()).toMatchObject(failure);
        expect(check('--staged')).toMatchObject(failure);
    });

    it('checks the staged tree of the current repository when using an external hook', () => {
        const pathOnly = '.github/workflows/forbidden.yml';
        const blob = git('rev-parse', 'HEAD:package.json').trim();
        git('update-index', '--add', '--cacheinfo', '100644', blob, pathOnly);
        expect(existsSync(path.join(fixture, '.github'))).toBe(false);
        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining(pathOnly) });
    });

    it('requires a new entry in the index, even for documentation-only changes', () => {
        write('guide.json', { updated: true });
        git('add', 'guide.json');
        write(journal, [day('2026-12-10', latest), day('2026-12-09', first)]);

        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining('добавьте новую запись') });

        git('add', journal);
        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining('README.md') });
        write('README.md', 'Atnaujinta.');
        git('add', 'README.md');
        expect(commit().status).toBe(0);
    });

    it('rejects editing or renaming an older entry in place of a new entry', () => {
        write(journal, [day('2026-12-09', { ...first, text: latest.text })]);
        git('add', journal);
        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining('добавьте новую запись') });

        write(journal, [day('2026-12-09', { ...first, id: 'renamed-release' })]);
        git('add', journal);
        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining('добавьте новую запись') });
    });

    it('accepts a new entry on an existing date after migrating the older format', () => {
        write(journal, [{ date: '2026-12-09', changes: { everyone: [first.text] } }]);
        git('add', journal);
        git('-c', 'core.hooksPath=' + path.join(fixture, 'disabled-hooks'), 'commit', '-qm', 'Fixture legacy journal');

        write(journal, [day('2026-12-09', first)]);
        git('add', journal);
        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining('добавьте новую запись') });

        write(journal, [day('2026-12-09', first, latest)]);
        git('add', journal);
        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining('README.md') });
        write('README.md', 'Atnaujinta.');
        git('add', 'README.md');
        expect(commit().status).toBe(0);
    });

    it.each([
        ['duplicate entry', [day('2026-12-10', latest, latest)], 'повторяется'],
        ['missing icon', [day('2026-12-10', { ...latest, icon: undefined })], 'пиктограммы'],
        ['unknown icon', [day('2026-12-10', { ...latest, icon: 'not-an-icon' })], 'пиктограммы'],
        ['invalid icon', [day('2026-12-10', { ...latest, icon: {} })], 'пиктограммы'],
        ['unknown section', [{ date: '2026-12-10', sections: { unknown: [latest] } }], 'раздел'],
        ['empty day', [{ date: '2026-12-10', sections: {} }], 'раздел'],
        ['invalid calendar date', [day('2026-02-31', latest)], 'дата'],
        ['oldest date first', [day('2026-12-09', first), day('2026-12-10', latest)], 'от новых к старым'],
        ['only whitespace', [day('2026-12-10', { ...latest, text: '   ' })], 'текст'],
    ])('rejects %s', (_case, data, reason) => {
        write(journal, data);
        git('add', journal);

        expect(commit()).toMatchObject({ status: 1, stderr: expect.stringContaining(reason) });
    });
});
