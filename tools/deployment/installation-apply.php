<?php

declare(strict_types=1);

use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use Illuminate\Database\Connection;

function installationDispatch(array $payload, mixed $input = null): array
{
    $op = $payload['op'];
    installationRequire(! array_diff_key($payload, array_flip(['op', 'files', 'paths', 'verified'])), 'unsupported parameters');
    if (str_starts_with($op, 'media-')) {
        return installationMedia(realpath(storage_path()).'/app', $payload);
    }
    $db = app('db')->connection();

    return match ($op) {
        'overview' => installationOverview($db),
        'geography' => installationGeography($db),
        'manifest' => installationManifest($db),
        'schema' => ['schema' => hash('sha256', installationJson(installationSchema($db)))],
        'integrity' => ['valid' => ! SqliteForeignKeyViolation::query()->exists() && SqliteIntegrityCheck::passes()],
        'apply' => installationApply($db, $input),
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

function installationInsert(Connection $db, string $table, array $columns, array $rows): void
{
    $inserts = [];
    foreach ($rows as $values) {
        installationRequire(count($values) === count($columns), 'row shape '.$table);
        $record = array_combine($columns, $values);
        if ($table === 'users') {
            // Fields omitted from the digest must never be smuggled into the resulting account.
            installationRequire($record === installationAccount($record), 'account contains session credentials');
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

function installationApply(Connection $db, mixed $stream): array
{
    [$phase, $manifest, $names] = installationRead($stream);
    $tables = installationSchema($db);
    $temporary = array_values(array_filter(array_keys($tables), 'installationEphemeral'));
    $expected = array_values(array_diff(array_keys($tables), $temporary));
    installationRequire($phase === 'start' && $names === $expected && array_keys($manifest['tables']) === $expected
        && $manifest['schema'] === hash('sha256', installationJson($tables)), 'schema mismatch');
    installationRequire(($manifest['tables']['users']['count'] ?? 0) > 0, 'empty source');
    $db->disableQueryLog();

    return $db->getSchemaBuilder()->withoutForeignKeyConstraints(function () use (
        $db, $stream, $tables, $temporary, $manifest, $expected
    ): array {
        return $db->transaction(function () use (
            $db, $stream, $tables, $temporary, $manifest, $expected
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
                if ($entry[0] === 'ranges' && $name === 'cities') {
                    // Same catalogue, different import time. Recheck every field, including the timestamps, before commit.
                    foreach ($entry[1] as [$start, $end, [$created, $updated]]) {
                        deploymentDataQuery($db, $name)->whereBetween('id', [$start, $end])
                            ->update(['created_at' => $created, 'updated_at' => $updated]);
                    }
                    $entry = installationRead($stream);
                } else {
                    while ($entry[0] === 'data') {
                        installationInsert($db, $name, $tables[$name]['columns'], $entry[1]);
                        $entry = installationRead($stream);
                    }
                }
                $signature = installationDigest($db, $name, $tables[$name]);
                installationRequire($signature === $manifest['tables'][$name], 'digest mismatch '.$name);
                $total += $signature['count'];
            }
            installationRequire($entry === ['end'] && fgetc($stream) === false && feof($stream), 'unexpected data');
            installationRequire(! SqliteForeignKeyViolation::query()->exists(), 'foreign keys');

            return ['rows' => $total, 'tables' => count($expected), 'cleared' => count($temporary), 'verified' => true];
        });
    });
}
