import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { copyFileSync, mkdtempSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '../..');
const port = Number(process.argv[2]);
if (!Number.isInteger(port) || port < 1024 || port > 65535) throw new Error('Provide an unprivileged test port.');
const php = process.env.PHP_BIN || 'php';
const fixture = mkdtempSync(path.join(tmpdir(), 'jobboard-e2e-'));
const database = path.join(fixture, 'database.sqlite');
const storage = path.join(fixture, 'storage');
const baseURL = `http://127.0.0.1:${port}`;
for (const item of ['framework/views', 'framework/cache', 'framework/sessions', 'app/private', 'logs']) {
    mkdirSync(path.join(storage, item), { recursive: true });
}
writeFileSync(database, '');

const env = {
    ...process.env,
    APP_ENV: 'testing',
    APP_DEBUG: 'false',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
    APP_URL: baseURL,
    FRONTEND_URL: baseURL,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    DB_URL: '',
    SESSION_DRIVER: 'database',
    SESSION_DOMAIN: '',
    SESSION_SECURE_COOKIE: 'false',
    SANCTUM_STATEFUL_DOMAINS: `127.0.0.1:${port}`,
    CACHE_STORE: 'database',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    BCRYPT_ROUNDS: '4',
    LARAVEL_STORAGE_PATH: storage,
    JOBBOARD_E2E_FIXTURE: fixture,
    APP_CONFIG_CACHE: path.join(fixture, 'config-cache.php'),
    APP_ROUTES_CACHE: path.join(fixture, 'route-cache.php'),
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
    run(php, ['artisan', 'migrate', '--force']);
    run(php, ['tools/testing/seed-browser.php']);
    // Test builds write to independent fixture directories and can overlap with the workspace build.
    run(process.execPath, ['node_modules/vite/bin/vite.js', 'build', '--bypass-lock', '--outDir', path.join(fixture, 'public/build')]);
    copyFileSync(path.join(root, 'public/favicon.png'), path.join(fixture, 'public/favicon.png'));
    run(php, ['artisan', 'config:cache'], runtimeEnv);
    run(php, ['artisan', 'route:cache'], runtimeEnv);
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
