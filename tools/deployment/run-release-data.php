<?php

declare(strict_types=1);
use App\Models\ContentManagement\EditorialPublication;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Localization\ManagedLocale;
use App\Models\Settings\DeploymentDataLink as ReleaseDataLink;
use App\Models\Settings\Theme;
use App\Models\SystemHealth\SqliteForeignKeyViolation as ReleaseForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use App\Models\Users\User;
use App\Queries\JobCategories\LpkCoverage;
use App\Services\JobCategories\LpkDataset;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection as ReleaseConnection;
use Illuminate\Database\QueryException as ReleaseQueryException;

/** @return array{string, string, int, int, string} Generated for one publication request. */
function releaseDataParameters(): array
{
    return ['__KEY_HASH__', '__BODY_HASH__', (int) '__EXPIRES_AT__', (int) '__PAYLOAD_LIMIT__', '__OPERATION__'];
}

[$expectedKeyHash, $expectedBodyHash, $expiresAt, $maxPayload, $operation] = releaseDataParameters();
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

function releaseIntegrity(ReleaseConnection $database): array
{
    $driver = $database->getDriverName();
    if ($driver === 'sqlite') {
        if (! SqliteIntegrityCheck::passes($database->getName())) {
            throw new RuntimeException('SQLite integrity check failed');
        }
        if (ReleaseForeignKeyViolation::on($database->getName())->exists()) {
            throw new RuntimeException('Foreign key check failed');
        }

        return ['driver' => $driver];
    }

    return ['driver' => $driver, 'checked' => deploymentMysqlIntegrity($database)];
}

$phase = 'payload';
$startedAt = hrtime(true);
try {
    $body = file_get_contents('php://input', length: $maxPayload + 1);
    if ($body === false || strlen($body) > $maxPayload || ! hash_equals($expectedBodyHash, hash('sha256', $body))) {
        throw new RuntimeException('Invalid deployment data digest');
    }
    $payload = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    unset($body);
    if (! @unlink(__FILE__)) {
        throw new RuntimeException('Unable to consume the release action');
    }
    $phase = 'bootstrap';
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    if (! $app->isProduction() || ! in_array(config('database.default'), ['sqlite', 'mysql', 'mariadb'], true)) {
        throw new RuntimeException('Unexpected deployment environment');
    }
    if ($operation === 'sign-in') {
        $phase = 'sign-in';
        echo json_encode(publishSignInNetwork($payload, $key, $_SERVER), JSON_THROW_ON_ERROR);

        return;
    }
    $database = $app->make('db')->connection();
    $driver = $database->getDriverName();
    if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
        throw new RuntimeException('Unexpected deployment environment');
    }
    if ($driver !== 'sqlite' && ! $database->getSchemaBuilder()->enableForeignKeyConstraints()) {
        throw new RuntimeException('Foreign key check failed');
    }
    $phase = 'migration';
    $migrator = $app->make('migrator');
    $migrations = array_keys($migrator->getMigrationFiles(database_path('migrations')));
    if ($operation !== 'merge') {
        $repository = $migrator->getRepository();
        if (! is_array($payload) || array_keys($payload) !== ['migration_digest'] || ! is_string($payload['migration_digest'])
            || ! hash_equals(hash('sha256', implode("\n", $migrations)), $payload['migration_digest'])
            || ! $repository->repositoryExists() || array_diff($repository->getRan(), $migrations) !== []) {
            throw new RuntimeException('Unexpected migration inventory');
        }
    }
    // A merge runs in several requests. Only the first one migrates; the others require it to have happened.
    $stage = $operation === 'merge' ? ($payload['stage'] ?? '') : null;
    if ($operation === 'merge' && ! in_array($stage, ['prepare', 'rows', 'finish'], true)) {
        throw new RuntimeException('Invalid deployment data stage');
    }
    if ($operation !== 'seed-system' && ($stage === null || $stage === 'prepare') && $kernel->call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException('Migration failed');
    }
    $applied = $migrator->getRepository()->getRan();
    if (array_diff($migrations, $applied) !== []) {
        throw new RuntimeException($operation === 'seed-system' ? 'Unexpected migration inventory' : 'Migration failed');
    }
    if ($operation !== 'merge') {
        sort($applied, SORT_STRING);
        $digest = hash('sha256', implode("\n", $applied));
        if (! hash_equals($payload['migration_digest'], $digest)) {
            throw new RuntimeException('Unexpected migration inventory');
        }
        $receipt = ['complete' => true, 'driver' => $driver, 'applied_release_migrations' => count($applied), 'migration_digest' => $digest];
        if ($operation === 'seed-system') {
            $phase = 'seed';
            if ($kernel->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]) !== 0) {
                throw new RuntimeException('System seeding failed');
            }
            $phase = 'lpk';
            $locales = LpkDataset::locales();
            $coverage = $app->make(LpkCoverage::class)->inspect(LpkDataset::read($locales), $locales, true, false);
            if ($coverage['issues'] !== []) {
                throw new RuntimeException('Occupation catalog coverage failed');
            }
            $receipt['lpk'] = [
                'sha256' => hash_file('sha256', database_path('data/occupations/lpk/catalog.json')),
                'coverage' => $coverage['coverage'],
            ];
            $receipt += [
                'system_seeded' => true,
                'system_counts' => [
                    'active_languages' => ManagedLocale::query()->where('active', true)->count(),
                    'references' => ReferenceEntry::query()->count(),
                    'professions' => ReferenceEntry::query()->where('kind', 'professions')->count(),
                    'published_policies' => EditorialPublication::query()->whereIn('slug', ['privacy', 'terms', 'cookies', 'accessibility'])
                        ->whereNotNull('published_at')->count(),
                ],
            ];
        }
        if ($operation === 'seed-system' || $driver !== 'sqlite') {
            $phase = 'integrity';
            $receipt += releaseIntegrity($database);
            $receipt += ['integrity_valid' => true, 'foreign_keys_valid' => true];
        }
        echo json_encode($receipt, JSON_THROW_ON_ERROR);

        return;
    }
    $measures = static fn (): array => [
        'elapsed_ms' => (int) ((hrtime(true) - $startedAt) / 1_000_000), 'peak_memory' => memory_get_peak_usage(true),
    ];
    if ($stage === 'prepare') {
        $phase = 'catalogs';
        foreach (['IconRegistrySeeder', 'PlatformThemeSeeder', 'LpkCatalogSeeder'] as $seeder) {
            if ($kernel->call('db:seed', ['--class' => $seeder, '--force' => true]) !== 0) {
                throw new RuntimeException('Catalog installation failed');
            }
        }
        if ($kernel->call('avatars:import') !== 0) {
            throw new RuntimeException('Avatar catalog installation failed');
        }
        echo json_encode(['complete' => true, 'applied_release_migrations' => count($migrations),
            'migration_digest' => hash('sha256', implode("\n", $migrations))] + $measures(), JSON_THROW_ON_ERROR);

        return;
    }
    if ($stage === 'rows') {
        $phase = 'merge';
        $registry = json_decode('__DATA_REGISTRY__', true, flags: JSON_THROW_ON_ERROR);
        $result = mergeDeploymentData($app->make('db')->connection(), $payload, config('filesystems.disks.local.root'), $registry);
        echo deploymentDataJson(['complete' => true] + $result + $measures());

        return;
    }
    $phase = 'integrity';
    $integrity = releaseIntegrity($database);
    $linked = [];
    foreach ($payload['tables'] as $table) {
        $linked[$table] = ReleaseDataLink::query()->where(['source' => $payload['source'], 'table_name' => $table])->count();
    }
    $users = User::query()->accountAvailable();
    $roles = [
        'admin' => (clone $users)->where('is_admin', true)->exists(),
        'employer' => (clone $users)->employers()->exists(),
        'candidate' => (clone $users)->candidates()->exists(),
    ];
    if (! Theme::query()->where('code', Theme::LIGHT)->has('publications')->exists()) {
        throw new RuntimeException('Default theme missing');
    }
    echo json_encode(['complete' => true, 'foreign_keys_valid' => true, 'integrity_valid' => true, 'available_roles' => $roles,
        'theme_published' => true, 'linked_records' => (object) $linked] + $integrity + $measures(), JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $issue = match ($error->getMessage()) {
        'Untrusted publishing network' => 'network',
        'Missing sign-in options', 'Unpaired sign-in options' => 'pairing',
        'Sign-in account mismatch' => 'accounts',
        'Geography references require a versioned update' => 'geography-version',
        'Foreign key check failed' => 'foreign-keys',
        'SQLite integrity check failed' => 'sqlite-integrity',
        'MySQL schema check failed' => 'mysql-schema',
        'Migration failed' => 'migration-failed',
        'Unexpected migration inventory' => 'migration-inventory',
        'System seeding failed' => 'seed-failed',
        'Occupation catalog coverage failed' => 'lpk-coverage',
        'Catalog entry missing' => 'catalog-missing',
        default => $error instanceof ReleaseQueryException ? (string) ($error->errorInfo[0] ?? 'database') : 'runtime',
    };
    if ($operation === 'merge' && str_starts_with($error->getMessage(), 'Deployment schema mismatch for ')) {
        $issue = $error->getMessage();
    }
    if ($error instanceof ReleaseQueryException) {
        $issue = match ((int) ($error->errorInfo[1] ?? 0)) {
            5, 6 => 'sqlite-busy',
            13 => 'sqlite-full',
            14 => 'sqlite-storage',
            default => $issue,
        };
    }
    echo json_encode(['complete' => false, 'phase' => $phase, 'issue' => $issue], JSON_THROW_ON_ERROR);
} finally {
    if (is_file(__FILE__)) {
        @unlink(__FILE__);
    }
}
