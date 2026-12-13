<?php

declare(strict_types=1);

use App\Models\Settings\PrivateImportRecord;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
foreach (['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_URL' => '', 'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array', 'LOG_CHANNEL' => 'null'] as $name => $value) {
    putenv($name.'='.$value);
    $_SERVER[$name] = $_ENV[$name] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
require $root.'/tools/deployment/merge-release-data.php';
require $root.'/tools/deployment/mysql-transfer.php';
require $root.'/tools/deployment/mysql-review.php';

bridgeRequire(reviewDigest('cities', [['latitude' => 54.72612345678901]]) !==
    reviewDigest('cities', [['latitude' => 54.72612345678902]]), 'coordinate precision');

$database = 'jobboard_test_'.bin2hex(random_bytes(12));
$local = [
    'driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => 3306, 'username' => 'root', 'password' => '',
    'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true, 'prefix' => '',
];
config(['database.connections.bridge_admin' => $local + ['database' => 'information_schema'],
    'database.connections.review_test' => $local + ['database' => $database]]);
$admin = DB::connection('bridge_admin')->getSchemaBuilder();
bridgeRequire($admin->createDatabase($database), 'Could not create fixture database');
try {
    DB::setDefaultConnection('review_test');
    $db = DB::connection();
    $s = $db->getSchemaBuilder();
    $definition = require database_path('migrations/2026_12_29_000001_create_private_import_queue.php');
    $ensure = require database_path('migrations/2026_12_29_000002_require_transactional_private_imports.php');
    config(['database.connections.review_test.engine' => 'MyISAM']);
    DB::purge('review_test');
    $definition->up();
    config(['database.connections.review_test.engine' => 'InnoDB']);
    DB::purge('review_test');
    $db = DB::connection();
    $s = $db->getSchemaBuilder();
    $ensure->up();
    $ensure->up();
    bridgeRequire(collect($s->getTables($database))->firstWhere('name', 'private_import_queue')['engine'] === 'InnoDB', 'storage engine');
    $s->create('users', static function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->boolean('is_admin');
        $table->string('password')->nullable();
    });
    $original = ['id' => 1, 'name' => 'Original', 'is_admin' => 0];
    $users = deploymentDataQuery($db, 'users');
    $users->insert($original);
    $input = ['source' => 'test', 'groups' => [['table' => 'users', 'rows' => [$original,
        ['id' => 2, 'name' => 'Foreign', 'is_admin' => 1]]]]];
    for ($i = 0; $i < 2; $i++) {
        $receipt = reviewReceive($db, $input);
        bridgeRequire($receipt['checked'] === 2 && $receipt['pending'] === 1 && $users->count() === 1, 'review');
        $record = PrivateImportRecord::query()->sole();
        bridgeRequire(! str_contains($record->getRawOriginal('encrypted_record'), 'Foreign')
            && str_contains($record->encrypted_record, 'Foreign'), 'encryption');
    }
    bridgeRequire(reviewAudit() === ['total' => 1, 'users' => 1, 'jobs' => 0], 'audit');
    $s->create('occupation_terms', static function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('reference_id');
        $table->string('locale');
        $table->string('sort_key');
        $table->string('normalized');
    });
    $term = ['id' => 7, 'reference_id' => 17, 'locale' => 'lt', 'sort_key' => '01', 'normalized' => 'one'];
    $other = ['id' => 2, 'reference_id' => 17, 'locale' => 'fr', 'sort_key' => '02', 'normalized' => 'two'];
    $group = ['source' => 'test', 'groups' => [['table' => 'occupation_terms', 'rows' => [$term, $other]]]];
    bridgeRequire(reviewReceive($db, $group)['pending'] === 2, 'two new terms');
    $term['id'] = 99;
    $term['sort_key'] = 'host-order';
    deploymentDataQuery($db, 'occupation_terms')->insert($term);
    bridgeRequire(reviewResolveMatches($db, 'test')['already_present'] === 1, 'matched local key');
    bridgeRequire(reviewReceive($db, $group)['pending'] === 1 && reviewAudit()['total'] === 2, 'keep distinct term');
    $input['groups'][0]['rows'][0]['password'] = 'forbidden';
    try {
        reviewReceive($db, $input);
        throw new RuntimeException('Unexpected credential');
    } catch (BridgeMismatch $e) {
        bridgeRequire($e->getMessage() === 'column mismatch users', 'column guard');
    }
    bridgeRequire(! reviewEligible('personal_access_tokens') && ! reviewEligible('sessions'), 'secret guard');
} finally {
    DB::purge('review_test');
    bridgeRequire($admin->dropDatabaseIfExists($database), 'Could not remove fixture');
}
echo "PRIVATE REVIEW VERIFIED\n";
