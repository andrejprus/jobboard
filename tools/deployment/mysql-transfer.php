<?php

declare(strict_types=1);

final class BridgeMismatch extends RuntimeException {}

function bridgeRequire(bool $condition, string $issue): void
{
    if (! $condition) {
        throw new BridgeMismatch($issue);
    }
}

/** These are the only high-volume tables in the initial installation. */
function bridgeCatalogs(): array
{
    return ['cities', 'occupation_reference_links', 'occupation_synonyms', 'occupation_terms',
        'icon_entries', 'reference_entries', 'reference_source_records', 'skills'];
}

function mysqlBridgeDispatch(array $input, string &$phase): array
{
    $phase = $input['action'];
    $db = app('db')->connection();
    bridgeRequire($db->getDriverName() === 'mariadb', 'unexpected driver');
    if ($phase === 'review') {
        return reviewReceive($db, $input);
    }
    if ($phase === 'resolve') {
        return reviewResolveMatches($db, $input['source']);
    }
    bridgeRequire($phase === 'verify', 'unknown operation');
    $checks = deploymentMysqlIntegrity($db);
    $checks['conditional_indexes'] = mysqlBridgeCheckIndexes($db);

    return [
        'complete' => true,
        'checks' => $checks,
        'users' => deploymentDataQuery($db, 'users')->count(),
        'jobs' => deploymentDataQuery($db, 'job_listings')->count(),
        'driver' => $db->getDriverName(),
        'reviewed' => reviewAudit(),
        'sqlite_present' => file_exists(database_path('database.sqlite')),
    ];
}
