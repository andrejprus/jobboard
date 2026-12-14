<?php

declare(strict_types=1);

use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use Illuminate\Contracts\Console\Kernel;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
require __DIR__.'/merge-release-data.php';
require __DIR__.'/installation-records.php';
require __DIR__.'/installation-workspace.php';

try {
    $request = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $destination = $request['destination'];
    config(['database.connections.sqlite.transaction_mode' => 'DEFERRED']);
    app('db')->purge('sqlite');
    $db = app('db')->connection();
    installationRequire($app->environment('local')
        && $db->getDriverName() === 'sqlite' && preg_match('~^https://[a-z0-9.-]+$~D', $destination) === 1,
        'only a local installation can be published');
    $db->transaction(function () use ($request, $db, $destination): void {
        if ($request['op'] === 'geography') {
            echo installationJson(installationGeography($db));

            return;
        }
        if (in_array($request['op'], ['inspect', 'workspace'], true)) {
            installationRequire(! SqliteForeignKeyViolation::query()->exists() && SqliteIntegrityCheck::passes(), 'source integrity');
            if ($request['op'] === 'inspect') {
                installationRequire(! deploymentDataQuery($db, 'contact_messages')->exists(), 'encrypted contacts require a separate transfer');
            }
            $migrator = app('migrator');
            $files = array_keys($migrator->getMigrationFiles(database_path('migrations')));
            $ran = $migrator->getRepository()->getRan();
            installationRequire(! array_diff($files, $ran) && ! array_diff($ran, $files), 'apply the outstanding migrations before publishing');
            echo installationJson($request['op'] === 'workspace'
                ? publicationExport($db, $destination, $request['paired'], $request['profiles'], $request['catalog'], $request['identities'])
                : installationManifest($db, $destination));

            return;
        }
        installationRequire($request['op'] === 'transfer', 'unknown source operation');
        $tables = installationSchema($db);
        $emit = static function (array $entry): void {
            echo installationJson($entry)."\n";
        };
        $emit(['start', $request['manifest'], $request['names']]);
        foreach (installationOrder($request['names']) as $name) {
            installationRequire(array_key_exists($name, $tables) && ! installationEphemeral($name), 'unsupported table');
            $emit(['table', $name]);
            if ($name === 'cities' && isset($request['geography'])) {
                installationRequire(installationGeography($db, $emit) === $request['geography'], 'source changed geography');

                continue;
            }
            $signature = installationDigest($db, $name, $tables[$name], $destination, $emit);
            installationRequire($signature === $request['manifest']['tables'][$name], 'source changed '.$name);
        }
        $emit(['end']);
    });
} catch (Throwable $exception) {
    fwrite(STDERR, ($exception instanceof InstallationMismatch ? $exception->getMessage() :
        get_class($exception).' '.basename($exception->getFile()).' '.$exception->getLine())."\n");
    exit(1);
}
