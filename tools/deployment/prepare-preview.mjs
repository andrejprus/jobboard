import { spawnSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { createFixture, fixtureEnvironment } from '../testing/fixture.mjs';

const cwd = fileURLToPath(new URL('../..', import.meta.url));
const root = createFixture('browser');
const env = { ...fixtureEnvironment(root, 'browser', 'https://jobboard.prus.dev'), JOBBOARD_E2E_FIXTURE: root, BCRYPT_ROUNDS: '12' };
for (const name of Object.keys(env)) if (name.startsWith('DEPLOY_FTP_')) delete env[name];
try {
    for (const args of [
        ['tools/testing/verify-fixture.php', root, 'browser'],
        ['artisan', 'migrate', '--force', '--no-interaction'],
        ['tools/deployment/prepare-preview.php'],
        ['tools/testing/verify-fixture.php', root, 'browser', '--integrity'],
    ]) {
        const result = spawnSync('php', args, { cwd, env, stdio: ['ignore', 'pipe', 'pipe'] });
        if (result.status !== 0) {
            process.stderr.write(result.stderr || '');
            throw new Error('Не удалось создать демонстрационную установку. Шаг ' + args[0]);
        }
    }
    process.stdout.write(root + '\n');
} catch (error) {
    rmSync(root, { force: true, recursive: true });
    throw error;
}
