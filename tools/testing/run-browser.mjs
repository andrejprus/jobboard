import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const cli = fileURLToPath(import.meta.resolve('@playwright/test/cli'));
const options = process.argv.slice(2);
const shardCount = 4;
const basePort = Number(process.env.JOBBOARD_E2E_PORT || 8161);
const runs = options.length > 0
    ? [{ args: options, port: basePort }]
    : Array.from({ length: shardCount }, (_, index) => ({
        args: ['--shard=' + (index + 1) + '/' + shardCount, '--output=test-results/e2e/shard-' + (index + 1)],
        port: basePort + index,
    }));

for (const { args, port } of runs) {
    const child = spawnSync(process.execPath, [cli, 'test', '--config', 'playwright.config.js', ...args], {
        env: { ...process.env, JOBBOARD_E2E_PORT: String(port) },
        stdio: 'inherit',
    });

    if (child.error) throw child.error;
    if (child.status !== 0) process.exit(child.status ?? 1);
}
