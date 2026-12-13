<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require $root.'/tools/deployment/mysql-schema.php';
require $root.'/tools/deployment/merge-release-data.php';

function verifyBridge(bool $test, string $reason): void
{
    if (! $test) {
        throw new RuntimeException($reason);
    }
}

foreach (['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
    'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'LOG_CHANNEL' => 'stderr'] as $name => $value) {
    putenv($name.'='.$value);
    $_SERVER[$name] = $_ENV[$name] = $value;
}
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$source = DB::connection();
verifyBridge($app->environment('testing') && $source->getDriverName() === 'sqlite' && $source->getDatabaseName() === ':memory:', 'Requires SQLite fixture');
verifyBridge($kernel->call('migrate', ['--force' => true]) === 0, 'Fixture migration failed');

$database = 'jobboard_test_'.bin2hex(random_bytes(12));
$local = [
    'driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => 3306, 'username' => 'root', 'password' => '',
    'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true, 'prefix' => '',
];
config(['database.connections.bridge_admin' => $local + ['database' => 'information_schema'],
    'database.connections.bridge_fixture' => $local + ['database' => $database]]);
$admin = DB::connection('bridge_admin')->getSchemaBuilder();
verifyBridge($admin->createDatabase($database), 'Could not create fixture database');
try {
    $target = DB::connection('bridge_fixture');
    $schema = $target->getSchemaBuilder();
    $from = $source->getSchemaBuilder();
    $guards = [
        'candidate_privacy_requests' => 'one_pending_privacy_request',
        'managed_languages' => 'one_default_language',
        'candidate_resumes' => 'candidate_resumes_primary',
        'job_form_drafts' => 'one_active_job_edit_draft',
        'recruitment_offers' => 'recruitment_offers_current',
    ];
    foreach ($guards as $name => $index) {
        $original = collect($from->getIndexes($name))->firstWhere('name', $index);
        verifyBridge($original && $original['unique'], 'Source uniqueness missing');
        $schema->create($name, static function ($table) use ($original, $index): void {
            $table->id();
            foreach ($original['columns'] as $column) {
                $table->unsignedBigInteger($column);
            }
            $table->json('fixture');
            $table->unsignedInteger('jb_unique_guard')->nullable()->virtualAsJson('fixture->marker');
            $table->unique([...$original['columns'], 'jb_unique_guard'], $index);
        });
    }
    verifyBridge(mysqlBridgeCheckIndexes($target) === count($guards), 'Conditional index contract');
    $languages = deploymentDataQuery($target, 'managed_languages');
    $languages->insert(['is_default' => 0, 'fixture' => '{}']);
    $languages->insert(['is_default' => 0, 'fixture' => '{}']);
    $languages->insert(['is_default' => 1, 'fixture' => '{"marker":1}']);
    try {
        $languages->insert(['is_default' => 1, 'fixture' => '{"marker":1}']);
        throw new RuntimeException('Missing conditional uniqueness');
    } catch (QueryException $error) {
        verifyBridge(($error->errorInfo[1] ?? null) === 1062, 'Unexpected conditional conflict');
    }
    $schema->table('managed_languages', static fn ($table) => $table->dropUnique('one_default_language'));
    try {
        mysqlBridgeCheckIndexes($target);
        throw new RuntimeException('Missing guard accepted');
    } catch (RuntimeException $error) {
        verifyBridge(str_contains($error->getMessage(), 'failed for managed_languages'), 'Wrong schema result');
    }
} finally {
    DB::purge('bridge_fixture');
    verifyBridge($admin->dropDatabaseIfExists($database), 'Could not remove fixture');
}
echo "MYSQL SCHEMA VERIFIED\n";
