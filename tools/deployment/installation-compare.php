<?php

declare(strict_types=1);

use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;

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

/**
 * Only this single-use verification request compares the common set of users and companies.
 * Independent registrations stay on their own installation, including their profiles.
 *
 * @param  list<int>  $additional
 * @param  Closure(): array  $read
 */
function publicationForSharedUsers(array $additional, Closure $read, array $companies = []): array
{
    if (! $additional && ! $companies) {
        return $read();
    }

    $original = User::getAllGlobalScopes();
    try {
        foreach ([User::class => $additional, Company::class => $companies] as $model => $ids) {
            if ($ids) {
                installationRequire(! $model::hasGlobalScope(__FUNCTION__), 'nested comparison');
                $model::addGlobalScope(__FUNCTION__, static fn (Builder $query) => $query->whereKeyNot($ids));
            }
        }

        return $read();
    } finally {
        foreach ([User::class, Company::class] as $model) {
            $scopes = $model::getAllGlobalScopes();
            unset($scopes[$model][__FUNCTION__]);
            if (isset($original[$model][__FUNCTION__])) {
                $scopes[$model][__FUNCTION__] = $original[$model][__FUNCTION__];
            }
            $model::setAllGlobalScopes($scopes);
        }
    }
}

function publicationCompare(Connection $db, array $payload, array $schema): array
{
    $changes = [];
    $total = 0;
    $additionalUsers = [];
    $additionalCompanies = [];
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
        $additional = array_diff_key($target, $source);
        $extra = count($additional);
        if ($name === 'users') {
            $additionalUsers = array_map('intval', array_column($additional, 'id'));
        }
        if ($name === 'companies') {
            $additionalCompanies = array_map('intval', array_column($additional, 'id'));
        }
        if ($fields || $missing || $extra) {
            $changes[$name] = compact('missing', 'extra', 'fields');
        }
    }

    $overview = publicationForSharedUsers($additionalUsers, publicationOverview(...), $additionalCompanies);

    return ['rows' => $total, 'changes' => $changes, 'overview' => $overview === $payload['overview']];
}
