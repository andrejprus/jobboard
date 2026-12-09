import { execFileSync } from 'node:child_process';
import { mkdtempSync, realpathSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { expect, it } from 'vitest';

it('uses the configured PHP executable and the operating system temporary directory', () => {
    const directory = mkdtempSync(path.join(tmpdir(), 'jobboard-toolchain-test-'));
    const helper = pathToFileURL(path.resolve('.unlazy/checks/lib.mjs')).href;
    try {
        const output = execFileSync(process.execPath, ['--input-type=module', '-e', `
            import { php86, tmpDir } from ${JSON.stringify(helper)};
            const probe = php86(['--print', 'process.env.PHPRC']);
            console.log(JSON.stringify({ result: probe.status, ini: probe.stdout.trim(), scratch: tmpDir('check') }));
        `], {
            encoding: 'utf8',
            env: { ...process.env, PHP_BIN: process.execPath, PHPRC: directory, TMPDIR: directory, TEMP: directory, TMP: directory },
        });
        expect(JSON.parse(output)).toMatchObject({
            result: 0,
            ini: directory,
            scratch: expect.stringContaining(path.join(realpathSync(directory), 'jobboard-check-')),
        });
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
});
