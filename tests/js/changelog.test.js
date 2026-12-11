// @vitest-environment node

import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

const hooks = fileURLToPath(new URL('../../.githooks/', import.meta.url));
const catalog = 'resources/js/localization/fixed/changelog.lt.json';
const journal = 'resources/js/modules/public/content/changelog.lt.json';
const first = { id: 'first-release', icon: 'website', text: 'Sukurta pirmoji svetainės versija.' };
const latest = { id: 'search-improved', icon: 'search', text: 'Darbo skelbimų paieška tapo patogesnė.' };
const day = (date, ...changes) => ({ date, sections: { website: changes } });

let fixture;

function git(...args) {
    return execFileSync('git', args, { cwd: fixture, encoding: 'utf8' });
}

function write(file, value) {
    const destination = path.join(fixture, file);
    mkdirSync(path.dirname(destination), { recursive: true });
    writeFileSync(destination, JSON.stringify(value));
}

function commit() {
    const { status, stderr } = spawnSync('git', ['commit', '-qm', 'Fixture change'], {
        cwd: fixture,
        encoding: 'utf8',
    });
    return { status, stderr };
}

beforeEach(() => {
    fixture = mkdtempSync(path.join(tmpdir(), 'jobboard-changelog-'));
    git('init', '-q', '-b', 'main');
    write('package.json', { name: 'jobboard-hook-fixture', private: true });
    write('package-lock.json', { lockfileVersion: 3, packages: {} });
    git('config', 'user.name', 'JobBoard fixture');
    git('config', 'user.email', 'fixture@example.test');
    git('config', 'commit.gpgsign', 'false');
    write('resources/js/components/icons/codes.generated.json', { website: 'tabler:world', search: 'tabler:search' });
    write(catalog, { sections: { website: 'Svetainė ir paieška' } });
    write(journal, [day('2026-12-09', first)]);
    git('add', '.');
    git('-c', 'core.hooksPath=' + path.join(fixture, 'disabled-hooks'), 'commit', '-qm', 'Fixture baseline');
    git('config', 'core.hooksPath', hooks);
});

afterEach(() => {
    rmSync(fixture, { recursive: true, force: true });
});

describe('mandatory changelog', () => {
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
