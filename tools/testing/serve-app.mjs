import { spawn, spawnSync } from 'node:child_process';
import { copyFileSync, cpSync, rmSync } from 'node:fs';
import path from 'node:path';
import { createFixture, fixtureEnvironment } from './fixture.mjs';

const root = path.resolve(import.meta.dirname, '../..');
const port = Number(process.argv[2]);
if (!Number.isInteger(port) || port < 1024 || port > 65535) throw new Error('Provide an unprivileged test port.');
const php = process.env.PHP_BIN || 'php';
const fixture = createFixture('browser');
const baseURL = `http://127.0.0.1:${port}`;
const env = {
    ...fixtureEnvironment(fixture, 'browser', baseURL),
    JOBBOARD_E2E_FIXTURE: fixture,
    GEOGRAPHY_DATASET_PATH: path.join(fixture, 'geography'),
};
const runtimeEnv = { ...env, APP_ENV: 'production' };

function run(command, args, environment = env) {
    const result = spawnSync(command, args, { cwd: root, env: environment, stdio: 'inherit' });
    if (result.error) throw result.error;
    if (result.status !== 0) throw new Error(`${command} ${args[0]} exited with code ${result.status}`);
}

function clean() {
    rmSync(fixture, { recursive: true, force: true });
}

try {
    run(php, ['tools/testing/verify-fixture.php', fixture, 'browser']);
    run(php, ['artisan', 'migrate', '--force']);
    run(php, ['tools/testing/verify-fixture.php', fixture, 'browser']);
    run(php, ['tools/testing/seed-browser.php']);
    // Test builds write to independent fixture directories and can overlap with the workspace build.
    const build = path.join(fixture, 'public/build');
    const visualBuild = process.env.JOBBOARD_E2E_VISUAL_ROUTES === '1' && process.env.JOBBOARD_VISUAL_BUILD;
    if (visualBuild) {
        cpSync(visualBuild, build, { recursive: true, errorOnExist: true, force: false });
    } else {
        run(process.execPath, ['node_modules/vite/bin/vite.js', 'build', '--bypass-lock', '--outDir', build]);
    }
    for (const file of ['favicon.png', 'service-worker.js']) {
        copyFileSync(path.join(root, 'public', file), path.join(fixture, 'public', file));
    }
    for (const directory of ['pwa', 'maps']) {
        cpSync(path.join(root, 'public', directory), path.join(fixture, 'public', directory), { recursive: true });
    }
    run(php, ['artisan', 'config:cache'], runtimeEnv);
    run(php, ['artisan', 'route:cache'], runtimeEnv);
    run(php, ['tools/testing/verify-fixture.php', fixture, 'browser-runtime'], runtimeEnv);
} catch (error) {
    clean();
    throw error;
}

const workerGroup = process.platform !== 'win32' && Number(runtimeEnv.PHP_CLI_SERVER_WORKERS || 0) > 1;
const server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', path.join(fixture, 'public'), 'tools/testing/router.php'], {
    cwd: root, env: runtimeEnv, stdio: 'inherit', detached: workerGroup,
});
server.on('error', (error) => { clean(); throw error; });
server.on('exit', (code) => {
    clean();
    process.exitCode = code ?? 0;
});
for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => {
        if (!workerGroup || !server.pid) {
            server.kill(signal);
            return;
        }

        try {
            process.kill(-server.pid, signal);
        } catch (error) {
            if (error.code !== 'ESRCH') throw error;
        }
    });
}
