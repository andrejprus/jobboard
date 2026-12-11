import { spawnSync } from 'node:child_process';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '../..');

for (const [command, args] of [
    [process.execPath, ['tools/changelog/check.mjs']],
    [process.env.PHP_BIN || 'php', ['tools/architecture/backend.php']],
    [process.env.PHP_BIN || 'php', ['tools/architecture/modules.php']],
    [process.execPath, ['tools/architecture/frontend.mjs']],
    [process.execPath, ['tools/architecture/design-system.mjs']],
    [process.execPath, ['tools/architecture/navigation-actions.mjs']],
    [process.execPath, ['tools/architecture/bundle.mjs']],
]) {
    const result = spawnSync(command, args, { cwd: root, stdio: 'inherit' });
    if (result.error) throw result.error;
    if (result.status !== 0) process.exit(result.status ?? 1);
}

console.log('ARCHITECTURE VERIFIED');
