import { execFileSync, spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const cli = fileURLToPath(import.meta.resolve('@playwright/test/cli'));
const config = 'playwright.config.js';
const options = process.argv.slice(2);
const basePort = Number(process.env.JOBBOARD_E2E_PORT || 8161);
const localeSweep = 'public-locale-sweep';
const reportRoot = 'test-results/e2e/run-' + Date.now() + '-' + process.pid;

function includesLocaleSweep(suite) {
    return suite.specs?.some((spec) => spec.tags.includes(localeSweep)) || suite.suites?.some(includesLocaleSweep);
}

function discover() {
    const output = execFileSync(process.execPath, [cli, 'test', '--config', config, '--list', '--reporter=json'], { encoding: 'utf8' });
    const { suites } = JSON.parse(output);
    if (!suites.length) throw new Error('Playwright did not discover any browser specifications.');
    const groups = suites.flatMap((suite) => {
        const file = '(?:^|[/\\\\])' + RegExp.escape(suite.file) + '$';
        const directory = reportRoot + '/' + suite.file.replace(/\.spec\.\w+$/, '');
        if (!includesLocaleSweep(suite)) return [[file, '--output=' + directory]];
        return [
            [file, '--grep-invert=@' + localeSweep, '--output=' + directory],
            [file, '--grep=@' + localeSweep, '--output=' + directory + '-locale-sweep'],
        ];
    });
    return groups.map((args, index) => ({ args, port: basePort + index }));
}

// A fresh database per specification isolates persisted preferences and keeps real API quotas enabled.
const runs = options.length ? [{ args: options, port: basePort }] : discover();
if (!options.length) console.log('Playwright artifacts: ' + reportRoot);
const failed = [];
for (const { args, port } of runs) {
    const child = spawnSync(process.execPath, [cli, 'test', '--config', config, ...args], {
        env: { ...process.env, JOBBOARD_E2E_PORT: String(port) },
        stdio: 'inherit',
    });
    if (child.status !== 0) {
        failed.push({ args, port, result: child.error?.message ?? child.signal ?? child.status ?? 1 });
    }
}
if (failed.length) {
    console.error(JSON.stringify(failed));
    process.exitCode = 1;
}
