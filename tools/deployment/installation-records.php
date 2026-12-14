<?php

declare(strict_types=1);

use App\Enums\Identity\AdminLevel;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\Users\User;
use Illuminate\Database\Connection;

final class InstallationMismatch extends RuntimeException {}

function installationRequire(bool $condition, string $reason): void
{
    if (! $condition) {
        throw new InstallationMismatch($reason);
    }
}

/** Remote and local diagnostics return counts only. */
function installationOverview(Connection $database): array
{
    $schema = $database->getSchemaBuilder();
    $counts = [];
    foreach ($schema->getTables($database->getDriverName() === 'sqlite' ? 'main' : $database->getDatabaseName()) as $table) {
        $name = $table['name'];
        $counts[$name] = deploymentDataQuery($database, $name)->count();
    }
    ksort($counts);

    return [
        'tables' => $counts,
        'secure' => request()->isSecure(),
        'post_limit' => ini_get('post_max_size'),
        'memory_limit' => ini_get('memory_limit'),
        'session' => config('session.driver'),
        'cache' => config('cache.default'),
        'administrators' => User::query()->where('is_admin', true)->count(),
        'owners' => User::query()->where('is_admin', true)->where('admin_level', AdminLevel::Owner)->count(),
        'accounts_with_2fa' => User::query()->whereNotNull('two_factor_confirmed_at')->count(),
        'foreign_keys_valid' => $database->getDriverName() === 'sqlite' ? ! SqliteForeignKeyViolation::query()->exists() : deploymentMysqlIntegrity($database),
        'space_available' => (int) @disk_free_space(base_path()),
    ];
}

/**
 * A mirror transports application data, never the server's environment or an active session.
 * The migration journal and FTS shadow records are maintained by Laravel and SQLite.
 */
function installationSchema(Connection $db): array
{
    $schema = $db->getSchemaBuilder();
    $tables = [];
    foreach ($schema->getTables($db->getDriverName() === 'sqlite' ? 'main' : $db->getDatabaseName()) as $table) {
        $name = $table['name'];
        if ($name === 'migrations' || preg_match('/^(geography_city_search|job_listing_search)(?:_|$)/D', $name)) {
            continue;
        }
        $columns = [];
        foreach ($schema->getColumns($name) as $column) {
            if ($column['generation'] === null) {
                $columns[] = $column['name'];
            }
        }
        sort($columns);
        $primary = [];
        foreach ($schema->getIndexes($name) as $index) {
            if ($index['primary']) {
                $primary = $index['columns'];
                break;
            }
        }
        installationRequire($primary !== [], 'missing primary key '.$name);
        $tables[$name] = ['columns' => $columns, 'key' => $primary];
    }
    ksort($tables);

    return $tables;
}

function installationEphemeral(string $table): bool
{
    return in_array($table, [
        'api_request_metrics', 'audit_logs', 'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs',
        'password_reset_tokens', 'personal_access_tokens', 'sessions', 'security_events', 'deployment_data_links',
        'translation_provider_credentials', 'idempotency_keys', 'application_write_requests', 'resume_write_requests',
        'indexing_attempts', 'indexing_requests', 'saved_search_deliveries', 'seo_audit_results', 'seo_audit_runs',
    ], true);
}

/** Session credentials and second-factor enrolment belong to a single installation. */
function installationAccount(array $row): array
{
    foreach (['remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_confirmed_at'] as $field) {
        if (array_key_exists($field, $row)) {
            $row[$field] = null;
        }
    }

    return $row;
}

/** @return Generator<int, list<mixed>> */
function installationRows(Connection $db, string $table, array $schema, ?string $destination = null): Generator
{
    if ($table === 'users' && $destination !== null) {
        // A full installation includes password hashes. Enforce the publisher's destination before reading them.
        installationRequire($destination === 'https://jobboard.prus.dev', 'unexpected account destination');
    }
    $query = deploymentDataQuery($db, $table)->select($schema['columns']);
    foreach ($schema['key'] as $key) {
        $query->orderBy($key);
    }
    $origin = rtrim((string) config('app.url'), '/');
    foreach ($query->cursor() as $record) {
        $row = $record->getAttributes();
        if ($table === 'users') {
            if ($destination !== null) {
                installationRequire(empty($row['two_factor_confirmed_at']), 'two factor enrollment requires a separate transition');
            }
            $row = installationAccount($row);
        }
        if ($destination !== null && $origin !== '' && $origin !== $destination) {
            foreach ($row as $key => $value) {
                if (is_string($value) && (str_contains($value, $origin) || str_contains($value, rawurlencode($origin)))) {
                    $row[$key] = str_replace(
                        [$origin.'/', rawurlencode($origin.'/')],
                        [$destination.'/', rawurlencode($destination.'/')],
                        $value,
                    );
                }
            }
        }
        yield array_values($row);
    }
}

function installationJson(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
}

/** The same ordered, length-independent byte stream is verified at both ends. */
function installationDigest(Connection $db, string $name, array $schema, ?string $destination = null, ?Closure $emit = null): array
{
    $hash = hash_init('sha256');
    $count = 0;
    $rows = [];
    $size = 0;
    foreach (installationRows($db, $name, $schema, $destination) as $row) {
        $encoded = installationJson($row);
        hash_update($hash, $encoded."\n");
        $count++;
        if ($emit !== null) {
            $rows[] = $row;
            $size += strlen($encoded);
            if ($size > 384 * 1024 || count($rows) >= 450) {
                $emit(['data', $rows]);
                $rows = [];
                $size = 0;
            }
        }
    }
    if ($rows !== []) {
        $emit(['data', $rows]);
    }

    return ['count' => $count, 'hash' => hash_final($hash)];
}

function installationManifest(Connection $db, ?string $destination = null, ?array $names = null): array
{
    $tables = installationSchema($db);
    $report = [];
    foreach ($tables as $name => $meta) {
        if (installationEphemeral($name) || ($names !== null && ! in_array($name, $names, true))) {
            continue;
        }
        $report[$name] = installationDigest($db, $name, $meta, $destination);
    }

    return [
        'schema' => hash('sha256', installationJson($tables)),
        'structure' => array_map(static fn (array $table): string => hash('sha256', installationJson($table)), $tables),
        'tables' => $report,
    ];
}

/** Verify the imported geography independently of the server's import timestamps. */
function installationGeography(Connection $db, ?Closure $emit = null): array
{
    $schema = installationSchema($db)['cities'];
    $rows = installationRows($db, 'cities', $schema);
    $hash = hash_init('sha256');
    $ranges = [];
    $last = -1;
    $span = null;
    foreach ($rows as $values) {
        $row = array_combine($schema['columns'], $values);
        $times = [$row['created_at'], $row['updated_at']];
        if ($emit && $span !== $times) {
            $ranges[] = [$row['id'], $row['id'], $times];
            $span = $times;
            $last++;
        } elseif ($emit) {
            $ranges[$last][1] = $row['id'];
        }
        unset($row['created_at'], $row['updated_at']);
        hash_update($hash, installationJson(array_values($row))."\n");
    }
    if ($emit) {
        $emit(['ranges', $ranges]);
    }

    return ['hash' => hash_final($hash)];
}

/** Respect permanent geography identifiers and the company, owner and recruitment guards. */
function installationOrder(array $names): array
{
    $parents = ['countries', 'regions', 'cities', 'users', 'reference_entries', 'companies', 'job_form_departments',
        'company_members', 'job_listings', 'applications', 'recruitment_talent_lists', 'recruitment_scorecard_templates'];

    return [...array_intersect($parents, $names), ...array_diff($names, $parents)];
}

function installationPermanent(string $name): bool
{
    return in_array($name, ['countries', 'regions', 'cities'], true);
}
