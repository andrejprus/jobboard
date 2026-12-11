<?php

declare(strict_types=1);
use App\Models\Settings\Theme;
use App\Models\Users\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException as ReleaseQueryException;

$expectedKeyHash = '__KEY_HASH__';
$expectedBodyHash = '__BODY_HASH__';
$expiresAt = (int) '__EXPIRES_AT__';
$maxPayload = (int) '__PAYLOAD_LIMIT__';
$key = $_SERVER['HTTP_X_JOBBOARD_RELEASE_KEY'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || time() > $expiresAt || ! hash_equals($expectedKeyHash, hash('sha256', $key))) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/json');
header('Cache-Control: no-store');
ini_set('display_errors', '0');
@set_time_limit(150);

/* __MERGE_ENGINE__ */

$phase = 'payload';
try {
    $body = file_get_contents('php://input', length: $maxPayload + 1);
    if ($body === false || strlen($body) > $maxPayload || ! hash_equals($expectedBodyHash, hash('sha256', $body))) {
        throw new RuntimeException('Invalid deployment data digest');
    }
    $payload = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    unset($body);
    $phase = 'bootstrap';
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    if (! $app->isProduction() || config('database.default') !== 'sqlite') {
        throw new RuntimeException('Unexpected deployment environment');
    }
    $phase = 'migration';
    $migrator = $app->make('migrator');
    $migrations = array_keys($migrator->getMigrationFiles(database_path('migrations')));
    $migrateOnly = '__OPERATION__' === 'migrate';
    if ($migrateOnly) {
        $repository = $migrator->getRepository();
        if (! $repository->repositoryExists() || array_diff($repository->getRan(), $migrations) !== []
            || ! hash_equals(hash('sha256', implode("\n", $migrations)), $payload['migration_digest'] ?? '')) {
            throw new RuntimeException('Unexpected migration inventory');
        }
    }
    if ($kernel->call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException('Migration failed');
    }
    $applied = $migrator->getRepository()->getRan();
    if (array_diff($migrations, $applied) !== []) {
        throw new RuntimeException('Migration failed');
    }
    if ($migrateOnly) {
        sort($applied, SORT_STRING);
        $digest = hash('sha256', implode("\n", $applied));
        if (! hash_equals($payload['migration_digest'], $digest)) {
            throw new RuntimeException('Unexpected migration inventory');
        }
        echo json_encode(['complete' => true, 'applied_release_migrations' => count($applied),
            'migration_digest' => $digest], JSON_THROW_ON_ERROR);

        return;
    }
    $phase = 'catalogs';
    foreach (['IconRegistrySeeder', 'PlatformThemeSeeder'] as $seeder) {
        if ($kernel->call('db:seed', ['--class' => $seeder, '--force' => true]) !== 0) {
            throw new RuntimeException('Catalog installation failed');
        }
    }
    if ($kernel->call('avatars:import') !== 0) {
        throw new RuntimeException('Avatar catalog installation failed');
    }
    $phase = 'merge';
    $registry = json_decode('__DATA_REGISTRY__', true, flags: JSON_THROW_ON_ERROR);
    $result = mergeDeploymentData($app->make('db')->connection(), $payload, config('filesystems.disks.local.root'), $registry);
    $users = User::query()->accountAvailable();
    $roles = [
        'admin' => (clone $users)->where('is_admin', true)->exists(),
        'employer' => (clone $users)->employers()->exists(),
        'candidate' => (clone $users)->candidates()->exists(),
    ];
    $themePublished = Theme::query()->where('code', Theme::LIGHT)->has('publications')->exists();
    if (! $themePublished) {
        throw new RuntimeException('Default theme missing');
    }
    echo deploymentDataJson(['complete' => true, 'applied_release_migrations' => count($migrations),
        'migration_digest' => hash('sha256', implode("\n", $migrations)), 'foreign_keys_valid' => true,
        'available_roles' => $roles, 'theme_published' => $themePublished, ...$result]);
} catch (Throwable $error) {
    $issue = match ($error->getMessage()) {
        'Geography references require a versioned update' => 'geography-version',
        'Foreign key check failed' => 'foreign-keys',
        'Migration failed' => 'migration-failed',
        'Unexpected migration inventory' => 'migration-inventory',
        default => $error instanceof ReleaseQueryException ? (string) ($error->errorInfo[0] ?? 'database') : 'runtime',
    };
    if (str_starts_with($error->getMessage(), 'Deployment schema mismatch for ')) {
        $issue = $error->getMessage();
    }
    if ($error instanceof ReleaseQueryException && in_array((int) ($error->errorInfo[1] ?? 0), [5, 6], true)) {
        $issue = 'sqlite-busy';
    }
    echo json_encode(['complete' => false, 'phase' => $phase, 'issue' => $issue], JSON_THROW_ON_ERROR);
} finally {
    unlink(__FILE__);
}
