<?php

declare(strict_types=1);

use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use Illuminate\Contracts\Console\Kernel;
use Pdo\Sqlite;

$root = dirname(__DIR__, 2);
$fixture = $argv[1] ?? '';
$mode = $argv[2] ?? '';
$browser = in_array($mode, ['browser', 'browser-runtime'], true);
$marker = $browser ? 'browser' : $mode;
$prefix = $browser ? 'e2e' : $mode;

$reject = static function (string $area): never {
    fwrite(STDERR, "Тестовая конфигурация отклонена. Область $area.\n");
    exit(1);
};

if (! in_array($mode, ['testing', 'unit', 'browser', 'browser-runtime'], true)
    || dirname($fixture) !== realpath(sys_get_temp_dir()) || realpath($fixture) !== $fixture
    || ! preg_match('/^jobboard-'.preg_quote($prefix, '/').'-[A-Za-z0-9_-]+$/D', basename($fixture))
    || is_link($fixture.'/.jobboard-test-fixture') || @file_get_contents($fixture.'/.jobboard-test-fixture') !== $marker."\n") {
    $reject('фикстура');
}

$cache = [
    'APP_CONFIG_CACHE' => 'config-cache.php', 'APP_ROUTES_CACHE' => 'route-cache.php',
    'APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php', 'APP_EVENTS_CACHE' => 'events.php',
];
foreach ($cache as $variable => $file) {
    if (getenv($variable) !== $fixture.DIRECTORY_SEPARATOR.$file || is_link($fixture.DIRECTORY_SEPARATOR.$file)
        || ($mode !== 'browser-runtime' && $variable === 'APP_CONFIG_CACHE' && file_exists($fixture.DIRECTORY_SEPARATOR.$file))) {
        $reject('пути кешей Laravel');
    }
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$storage = $fixture.DIRECTORY_SEPARATOR.'storage';
$database = $fixture.DIRECTORY_SEPARATOR.'database.sqlite';
$expected = $mode === 'unit' ? ':memory:' : $database;
$environment = $mode === 'browser-runtime' ? 'production' : 'testing';
$store = $browser ? 'database' : 'array';

if (! $app->environment($environment) || config('app.debug')) {
    $reject('окружение');
}
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.driver') !== 'sqlite'
    || config('database.connections.sqlite.url') || config('database.connections.sqlite.database') !== $expected
    || ($mode !== 'unit' && (! is_file($database) || is_link($database) || realpath($database) !== $database))) {
    $reject('база данных');
}
if (realpath($app->storagePath()) !== $storage || realpath($storage) !== $storage
    || realpath((string) config('view.compiled')) !== realpath($storage.'/framework/views')) {
    $reject('хранилище');
}
foreach (['app/private', 'app/public', 'framework/views', 'framework/cache', 'framework/sessions', 'logs'] as $directory) {
    $expectedDirectory = $storage.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory);
    if (realpath($expectedDirectory) !== $expectedDirectory) {
        $reject('подкаталог хранилища');
    }
}
if (config('filesystems.default') !== 'local' || realpath((string) config('filesystems.disks.local.root')) !== realpath($storage.'/app/private')
    || realpath((string) config('filesystems.disks.public.root')) !== realpath($storage.'/app/public')) {
    $reject('диски');
}
if (config('cache.default') !== $store || config('session.driver') !== $store
    || (config('cache.stores.database.connection') ?? 'sqlite') !== 'sqlite'
    || (config('cache.stores.database.lock_connection') ?? 'sqlite') !== 'sqlite'
    || (config('session.connection') ?? 'sqlite') !== 'sqlite'
    || config('mail.default') !== 'array' || config('mail.verification_mailer') !== 'array'
    || config('mail.mailers.smtp.username') || config('mail.mailers.smtp.password') || config('mail.mailers.smtp.url')
    || config('queue.default') !== 'sync' || ! in_array(config('broadcasting.default'), [null, 'null'], true)) {
    $reject('кеш, сессии и транспорт');
}

$check = $argv[3] ?? '';
if (in_array($check, ['--schema', '--integrity'], true)) {
    config(['database.connections.sqlite.options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]]);
    $migrator = $app->make('migrator');
    $migrations = array_keys($migrator->getMigrationFiles(database_path('migrations')));
    if (! $migrator->repositoryExists() || array_diff($migrations, $migrator->getRepository()->getRan()) !== []) {
        $reject('миграции');
    }
}

if ($check === '--integrity') {
    if (! SqliteIntegrityCheck::passes()) {
        $reject('целостность SQLite');
    }
    if (SqliteForeignKeyViolation::query()->exists()) {
        $reject('внешние ключи SQLite');
    }
}

echo "TEST FIXTURE VERIFIED\n";
