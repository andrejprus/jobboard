import assert from 'node:assert/strict';
import { mkdtempSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { pathToFileURL } from 'node:url';
import { countryFlagAssets } from '../assets/country-flags.mjs';
import { assertPwaAssets } from '../assets/pwa-styles.mjs';

function fixture(t) {
    const folder = mkdtempSync(join(tmpdir(), 'jobboard assets '));
    t.after(() => rmSync(folder, { force: true, recursive: true }));
    return realpathSync(folder);
}

test('the recovery assets must exist independently of the bundled styles', async t => {
    await assertPwaAssets();
    await assert.rejects(assertPwaAssets(pathToFileURL(fixture(t) + '/')), { code: 'ENOENT' });
});

test('each flag URL resolves to an emitted SVG for nested mobile and Laravel builds', async t => {
    const folder = fixture(t);
    for (const [mode, base] of [['capacitor', './'], ['web', '/build/']]) {
        const flags = countryFlagAssets();
        const emitted = new Map();
        flags.configResolved({ command: 'build', base, build: { assetsDir: 'assets' } });
        flags.buildStart.call({ emitFile({ fileName, source }) {
            assert.ok(source.length > 0);
            emitted.set(fileName.split('/').at(-1), fileName);
        } });
        const module = join(folder, mode + '.mjs');
        writeFileSync(module, flags.load(flags.resolveId('virtual:country-flags')));
        const { flagCodes, flagDirectory } = await import(pathToFileURL(module));
        assert.ok(flagCodes.has('lt'));
        assert.equal(flagCodes.size, emitted.size);
        for (const code of flagCodes) {
            const file = emitted.get(code + '.svg');
            assert.ok(file, code);
            const expected = base === './' ? new URL(file.slice('assets/'.length), pathToFileURL(module)).href : base + file;
            assert.equal(flagDirectory + code + '.svg', expected);
        }
    }
});
