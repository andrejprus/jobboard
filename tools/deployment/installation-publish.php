<?php

declare(strict_types=1);

function publicationDispatch(array $payload): array
{
    $db = app('db')->connection();
    $op = $payload['op'];
    $paired = publicationAccounts($_SERVER['REMOTE_ADDR']);
    if ($op === 'publication-info') {
        return installationOverview($db) + ['paired' => $paired,
            'catalog' => publicationCatalog($db), 'identities' => publicationIdentities($db),
            'profiles' => deploymentDataQuery($db, 'candidate_profiles')->whereIn('user_id', $paired)->pluck('id', 'user_id'),
            'schema' => hash('sha256', installationJson(publicationSchema($db)))];
    }
    if (in_array($op, ['media-probe', 'media-verify', 'media-write'], true)) {
        return installationMedia(realpath(storage_path()).'/app', $payload, true);
    }
    $schema = publicationSchema($db);
    installationRequire(($payload['paired'] ?? null) === $paired && array_keys($payload['tables'] ?? []) === array_keys($schema)
        && ($payload['schema'] ?? '') === hash('sha256', installationJson($schema)) && ! empty($payload['tables']['users']), 'workspace schema or account mismatch');

    installationRequire(hash_equals(hash('sha256', installationJson(publicationCatalog($db))), $payload['catalog']), 'catalog changed');

    $locations = array_map(static fn ($group) => $group['ids'], $payload['geography']);
    installationRequire(publicationGeography($db, $locations) === $payload['geography'], 'geography mismatch');

    return match ($op) {
        'publication-write' => publicationWrite($db, $payload, $schema),
        'publication-compare' => publicationCompare($db, $payload, $schema),
        default => throw new InstallationMismatch('unsupported publication operation'),
    };
}
