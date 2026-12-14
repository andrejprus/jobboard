import { randomBytes } from 'node:crypto';
import { lstatSync, mkdtempSync, mkdirSync, realpathSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, dirname, join, resolve } from 'node:path';

const files = ['database.sqlite', 'storage', 'storage/app', 'storage/app/private', 'storage/app/public', 'storage/framework',
    'storage/framework/views', 'storage/framework/cache', 'storage/framework/sessions', 'storage/logs'];
const protocols = new Set(['testing', 'browser', 'unit']);
const testRoot = () => realpathSync(tmpdir());

export function createFixture(mode) {
    if (!protocols.has(mode)) throw new Error('Неизвестный режим тестовой фикстуры.');
    const fixture = mkdtempSync(join(testRoot(), 'jobboard-' + (mode === 'browser' ? 'e2e' : mode) + '-'));
    for (const directory of files.slice(1)) mkdirSync(join(fixture, directory), { recursive: true });
    writeFileSync(join(fixture, 'database.sqlite'), '', { flag: 'wx', mode: 0o600 });
    writeFileSync(join(fixture, '.jobboard-test-fixture'), mode + '\n', { flag: 'wx', mode: 0o600 });
    return fixture;
}

export function fixtureEnvironment(fixture, mode, baseURL = 'http://127.0.0.1') {
    const storage = join(fixture, 'storage');
    const browser = mode === 'browser';
    const isolation = {
        APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        ...(browser ? { APP_NAME: 'Portal Fixture' } : {}),
        APP_URL: baseURL, FRONTEND_URL: baseURL, DB_CONNECTION: 'sqlite', DB_URL: '',
        DB_DATABASE: mode === 'unit' ? ':memory:' : join(fixture, 'database.sqlite'),
        SESSION_DRIVER: browser ? 'database' : 'array', SESSION_DOMAIN: '', SESSION_SECURE_COOKIE: 'false',
        SESSION_CONNECTION: 'sqlite', SESSION_STORE: '(null)', SESSION_TABLE: 'sessions',
        SANCTUM_STATEFUL_DOMAINS: new URL(baseURL).host, CACHE_STORE: browser ? 'database' : 'array',
        DB_CACHE_CONNECTION: 'sqlite', DB_CACHE_LOCK_CONNECTION: 'sqlite', DB_CACHE_TABLE: 'cache', DB_CACHE_LOCK_TABLE: 'cache_locks',
        QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array', MAIL_VERIFICATION_MAILER: 'array', MAIL_CONTACT_TO: '', MAIL_CONTACT_MAILER: 'array', MAIL_URL: '',
        MAIL_HOST: '127.0.0.1', MAIL_PORT: '2525', MAIL_SCHEME: 'smtp', MAIL_USERNAME: '', MAIL_PASSWORD: '',
        MAIL_FROM_ADDRESS: 'notification@example.test', BROADCAST_CONNECTION: 'null', FILESYSTEM_DISK: 'local',
        GOOGLE_INDEXING_ENABLED: 'false', GOOGLE_INDEXING_CREDENTIALS_FILE: '', SEO_INDEXING_SITE_URL: '',
        GOOGLE_SEARCH_CONSOLE_PROPERTY: '', GOOGLE_SEARCH_CONSOLE_CREDENTIALS_FILE: '',
        BING_WEBMASTER_SITE_URL: '', BING_WEBMASTER_API_KEY_FILE: '',
        BCRYPT_ROUNDS: '4', LOG_CHANNEL: 'null', LARAVEL_STORAGE_PATH: storage, VIEW_COMPILED_PATH: join(storage, 'framework/views'),
        APP_CONFIG_CACHE: join(fixture, 'config-cache.php'), APP_ROUTES_CACHE: join(fixture, 'route-cache.php'),
        APP_SERVICES_CACHE: join(fixture, 'services.php'), APP_PACKAGES_CACHE: join(fixture, 'packages.php'),
        APP_EVENTS_CACHE: join(fixture, 'events.php'),
    };
    return { ...process.env, ...isolation };
}

export function verifiedFixturePath(value) {
    try {
        if (!value) return null;
        const path = resolve(value);
        if (dirname(path) !== testRoot() || !/^jobboard-testing-[\w-]+$/u.test(basename(path)) || realpathSync(path) !== path) return null;
        for (const entry of ['.jobboard-test-fixture', ...files]) {
            if (lstatSync(join(path, entry)).isSymbolicLink()) return null;
        }
        return path;
    } catch { return null; }
}
