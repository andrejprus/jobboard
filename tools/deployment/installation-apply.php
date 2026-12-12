<?php

declare(strict_types=1);

use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use App\Models\Users\User;
use Illuminate\Database\Connection;

function installationPreview(string $root, bool $create): void
{
    if ($create) {
        foreach (['', '/storage', '/storage/app', '/storage/app/private', '/storage/app/public', '/storage/framework',
            '/storage/framework/cache', '/storage/framework/cache/data', '/storage/framework/sessions',
            '/storage/framework/views', '/storage/logs'] as $directory) {
            $path = $root.$directory;
            installationRequire((is_dir($path) || mkdir($path, 0700)) && realpath($path) === $path, 'preview directory');
        }
        if (is_file($root.'/ready.json')) {
            installationRequire(! is_link($root.'/ready.json') && unlink($root.'/ready.json'), 'preview busy');
        }
    }
    $file = $root.'/database.sqlite';
    if ($create && ! is_file($file)) {
        umask(0077);
        installationRequire(fclose(fopen($file, 'xb')), 'preview file');
    }
    installationRequire(is_file($file) && realpath($file) === $file && stat($file)['nlink'] === 1
        && realpath(app('db')->connection()->getDatabaseName()) !== $file, 'preview isolation');
    config([
        'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => $file,
        'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'null',
    ]);
    app('db')->purge('sqlite');
    installationRequire(realpath(app('db')->connection()->getDatabaseName()) === $file, 'preview connection');
    if ($create) {
        $kernel = app(Illuminate\Contracts\Console\Kernel::class);
        installationRequire($kernel->call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, 'preview migrations');
    }
}

function installationEnablePreview(string $root, array $settings): array
{
    installationRequire(($settings['version'] ?? 0) === 1 && ($settings['host'] ?? null) === 'jobboard.prus.dev'
        && preg_match('/^[a-f0-9]{32}$/D', $settings['generation']) === 1
        && count($settings['accounts']) === 3 && User::query()->count() === 3, 'preview accounts');
    foreach (['admin', 'candidate', 'employer'] as $role) {
        $account = $settings['accounts'][$role];
        $user = User::query()->where('email', $role.'@preview.invalid')->where('is_demo', true)->accountAvailable()->sole();
        installationRequire($user->cabinet() === $role && $account['email'] === $user->email
            && preg_match('/^[a-zA-Z0-9]{20}$/D', $account['password']) === 1
            && password_verify($account['password'], $user->password), 'preview role');
    }
    umask(0077);
    $handle = fopen($root.'/ready.json', 'xb');
    $content = installationJson($settings);
    installationRequire($handle && fwrite($handle, $content) === strlen($content) && fclose($handle), 'preview activation');

    return ['ready' => true];
}

function installationDispatch(array $payload, mixed $input = null): array
{
    $op = $payload['op'];
    $preview = ($payload['preview'] ?? false) === true;
    $root = realpath(storage_path()).'/framework/jobboard-preview';
    if ($preview) {
        installationPreview($root, $op === 'preview-create');
    }
    $db = app('db')->connection();
    if (str_starts_with($op, 'media-')) {
        return installationMedia($preview ? $root.'/storage/app' : realpath(storage_path()).'/app', $payload);
    }
    if ($op === 'preview-create' && $preview) {
        return ['created' => true];
    }
    if ($op === 'enable-preview' && $preview) {
        return installationEnablePreview($root, $payload['settings']);
    }

    return match ($op) {
        'overview' => installationOverview($db),
        'geography' => installationGeography($db),
        'manifest' => installationManifest($db, $preview),
        'schema' => ['schema' => hash('sha256', installationJson(installationSchema($db)))],
        'integrity' => ['valid' => ! SqliteForeignKeyViolation::query()->exists() && SqliteIntegrityCheck::passes()],
        'apply' => installationApply($db, $input, $preview),
        default => throw new InstallationMismatch('unsupported operation'),
    };
}

/** @return list<mixed> */
function installationRead(mixed $stream): array
{
    $line = fgets($stream, 8 * 1024 * 1024);
    installationRequire(is_string($line) && str_ends_with($line, "\n"), 'incomplete data stream');

    return json_decode($line, true, flags: JSON_THROW_ON_ERROR);
}

function installationInsert(Connection $db, string $table, array $columns, array $rows, bool $preview, string $disabled): void
{
    $inserts = [];
    foreach ($rows as $values) {
        installationRequire(count($values) === count($columns), 'row shape '.$table);
        $record = array_combine($columns, $values);
        if ($table === 'users') {
            installationRequire(! $preview || $record['is_demo'], 'non-demo user in preview');
            if (! $preview && $record['is_demo']) {
                $record['password'] = $disabled;
            }
        }
        $inserts[] = $record;
    }
    foreach (array_chunk($inserts, min(300, intdiv(30000, count($columns)))) as $batch) {
        if (installationPermanent($table)) {
            deploymentDataQuery($db, $table)->upsert($batch, ['id'], array_values(array_diff($columns, ['id'])));
        } else {
            installationRequire(deploymentDataQuery($db, $table)->insert($batch), 'write '.$table);
        }
    }
}

function installationApply(Connection $db, mixed $stream, bool $preview): array
{
    [$phase, $manifest, $names] = installationRead($stream);
    $tables = installationSchema($db);
    $temporary = array_values(array_filter(array_keys($tables), 'installationEphemeral'));
    $expected = array_values(array_diff(array_keys($tables), $temporary));
    installationRequire($phase === 'start' && $names === $expected && array_keys($manifest['tables']) === $expected
        && $manifest['schema'] === hash('sha256', installationJson($tables)), 'schema mismatch');
    installationRequire(($manifest['tables']['users']['count'] ?? 0) > 0, 'empty source');
    $disabled = password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
    $db->disableQueryLog();

    return $db->getSchemaBuilder()->withoutForeignKeyConstraints(function () use (
        $db, $stream, $preview, $tables, $temporary, $manifest, $expected, $disabled
    ): array {
        return $db->transaction(function () use (
            $db, $stream, $preview, $tables, $temporary, $manifest, $expected, $disabled
        ): array {
            foreach ($temporary as $table) {
                deploymentDataQuery($db, $table)->delete();
            }
            $order = installationOrder($expected);
            foreach (array_reverse($order) as $name) {
                if (! installationPermanent($name)) {
                    deploymentDataQuery($db, $name)->delete();
                }
            }
            $entry = installationRead($stream);
            $total = 0;
            foreach ($order as $name) {
                installationRequire($entry === ['table', $name], 'out of order '.$name);
                $entry = installationRead($stream);
                if ($entry[0] === 'ranges' && ! $preview && $name === 'cities') {
                    // Same catalogue, different import time. Recheck every field, including the timestamps, before commit.
                    foreach ($entry[1] as [$start, $end, [$created, $updated]]) {
                        deploymentDataQuery($db, $name)->whereBetween('id', [$start, $end])
                            ->update(['created_at' => $created, 'updated_at' => $updated]);
                    }
                    $entry = installationRead($stream);
                } else {
                    while ($entry[0] === 'data') {
                        installationInsert($db, $name, $tables[$name]['columns'], $entry[1], $preview, $disabled);
                        $entry = installationRead($stream);
                    }
                }
                $signature = installationDigest($db, $name, $tables[$name], $preview);
                installationRequire($signature === $manifest['tables'][$name], 'digest mismatch '.$name);
                $total += $signature['count'];
            }
            installationRequire($entry === ['end'] && fgetc($stream) === false && feof($stream), 'unexpected data');
            installationRequire(! SqliteForeignKeyViolation::query()->exists(), 'foreign keys');

            return ['rows' => $total, 'tables' => count($expected), 'cleared' => count($temporary), 'verified' => true];
        });
    });
}
