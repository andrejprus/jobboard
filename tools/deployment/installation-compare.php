<?php

declare(strict_types=1);

use Illuminate\Database\Connection;

/** SQLite returns integers for whole decimals. MariaDB returns fixed precision strings. */
function publicationDifference(array $source, array $target, string $table = '', ?int $pairedCandidate = null): array
{
    $different = [];
    foreach ($source as $field => $value) {
        $actual = $target[$field];
        if ($actual === $value || ($actual !== null && $value !== null && (string) $actual === (string) $value)) {
            continue;
        }
        if ((is_float($value) || is_int($value)) && is_string($actual)
            && preg_match('/^-?[0-9]+\.[0-9]+$/D', $actual) && (float) $actual === (float) $value) {
            continue;
        }
        if ($table === 'candidate_profiles' && $field === 'data') {
            $remote = json_decode($actual, true, flags: JSON_THROW_ON_ERROR);
            if (publicationProfileFields($source, $remote, $pairedCandidate) == $remote) {
                continue;
            }
        }
        $different[] = $field;
    }

    return $different;
}

function publicationProfileFields(array $source, array $remote, ?int $pairedCandidate): array
{
    $local = json_decode($source['data'], true, flags: JSON_THROW_ON_ERROR);
    if ($pairedCandidate !== null && $source['user_id'] === $pairedCandidate) {
        // Initial registration duplicates these fields from the sign-in identity. Never retain a previous identity.
        unset($remote['first_name'], $remote['last_name'], $remote['locale']);
    }

    return $local + $remote;
}

function publicationKey(array $row, array $meta): string
{
    $key = [];
    foreach ($meta['key'] as $field) {
        installationRequire(isset($row[$field]), 'missing key');
        $key[$field] = (string) $row[$field];
    }

    return hash('sha256', installationJson($key));
}

function publicationRows(array $values, array $meta): array
{
    $rows = [];
    foreach ($values as $row) {
        $record = array_combine($meta['columns'], $row);
        $key = publicationKey($record, $meta);
        installationRequire(! isset($rows[$key]), 'duplicate key');
        $rows[$key] = $record;
    }

    return $rows;
}

function publicationRead(Connection $db, string $table, array $meta, bool $lock = false): array
{
    $query = deploymentDataQuery($db, $table)->select($meta['columns']);
    if ($lock) {
        $query->lockForUpdate();
    }
    $rows = [];
    foreach ($query->cursor() as $item) {
        $record = $item->getAttributes();
        if ($table === 'user_settings') {
            $record['data'] = deploymentAccountPreferences($record['data']);
        }
        $rows[publicationKey($record, $meta)] = $record;
    }

    return $rows;
}

function publicationCompare(Connection $db, array $payload, array $schema): array
{
    $changes = [];
    $total = 0;
    foreach ($schema as $name => $meta) {
        $source = publicationRows($payload['tables'][$name], $meta);
        $total += count($source);
        $target = publicationRead($db, $name, $meta);
        $fields = [];
        foreach (array_intersect_key($source, $target) as $key => $row) {
            foreach (publicationDifference($row, $target[$key], $name, $payload['paired']['candidate']) as $field) {
                $fields[$field] = ($fields[$field] ?? 0) + 1;
            }
        }
        $missing = count(array_diff_key($source, $target));
        $extra = count(array_diff_key($target, $source));
        if ($fields || $missing || $extra) {
            $changes[$name] = compact('missing', 'extra', 'fields');
        }
    }

    $overview = publicationOverview();

    return ['rows' => $total, 'changes' => $changes, 'overview' => $overview === $payload['overview']];
}
