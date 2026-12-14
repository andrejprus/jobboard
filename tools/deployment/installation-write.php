<?php

declare(strict_types=1);

use App\Models\Settings\PlatformSetting;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

function publicationFingerprint(array $record): string
{
    // Sign-in updates updated_at even when none of the published fields changed.
    unset($record['updated_at']);

    return hash('sha256', installationJson($record));
}

/** Initial alignment is limited to the paired accounts and recognised common catalog records. */
function publicationAcceptExisting(string $table, array $row, array $paired, array $changed): bool
{
    $fields = match ($table) {
        'users' => in_array($row['id'], $paired, true)
            ? ['avatar_asset_id', 'email_verified_at', 'first_name', 'last_name', 'name', 'preferred_locale'] : null,
        'candidate_profiles' => $row['user_id'] === $paired['candidate'] ? ['data'] : null,
        'avatar_assets' => ['assignable'],
        'media_assets' => ['attribution'],
        'media_attachments' => ['media_asset_id'],
        'platform_content', 'platform_content_revisions', 'theme_publications' => ['published_at'],
        'categories', 'job_detail_sections', 'job_types', 'managed_languages', 'platform_settings',
        'seo_settings', 'seo_templates', 'themes' => [],
        default => null,
    };

    return $fields !== null && ! array_diff($changed, ['created_at', 'updated_at', ...$fields]);
}

function publicationWriteTable(Connection $db, string $table, array $meta, array $values, array $paired, array $passwords): array
{
    $rows = publicationRows($values, $meta);
    $links = ['source' => 'jobboard.test:workspace', 'table_name' => $table];
    $known = deploymentDataQuery($db, 'deployment_data_links')->where($links)->lockForUpdate()->pluck('field_hashes', 'source_key')->all();
    $existing = publicationRead($db, $table, $meta, true);
    $inserts = [];
    $updates = 0;
    $keys = array_flip($meta['key']);
    foreach ($rows as $id => $row) {
        $current = $existing[$id] ?? null;
        if ($current === null) {
            installationRequire(! isset($known[$id]), 'record deleted on destination '.$table);
            if ($table === 'users') {
                installationRequire(isset($passwords[$row['id']]), 'unplanned account');
                $row['password'] = $passwords[$row['id']];
            }
            $inserts[] = $row;

            continue;
        }
        $changed = publicationDifference($row, $current, $table, $paired['candidate']);
        if (! $changed) {
            continue;
        }
        if ($table === 'users') {
            installationRequire(! array_intersect($changed, ['email', 'is_admin', 'admin_level', 'role', 'blocked_at',
                'blocked_reason', 'account_deleted_at']), 'account identity or access conflict');
        }
        if (isset($known[$id])) {
            installationRequire($known[$id] === publicationFingerprint($current), 'destination changed '.$table);
        } else {
            installationRequire(publicationAcceptExisting($table, $row, $paired, $changed), 'unrelated destination record '.$table);
        }
        $patch = array_intersect_key($row, array_flip($changed));
        if ($table === 'candidate_profiles' && isset($patch['data'])) {
            $patch['data'] = installationJson(publicationProfileFields($row,
                json_decode($current['data'], true, flags: JSON_THROW_ON_ERROR), $paired['candidate']));
        }
        if ($table === 'user_settings' && isset($patch['data'])) {
            $original = deploymentDataQuery($db, $table)->where(array_intersect_key($current, $keys))->value('data');
            $patch['data'] = deploymentAccountPreferences($patch['data'], $original);
        }
        deploymentDataQuery($db, $table)->where(array_intersect_key($current, $keys))->update($patch);
        $updates++;
    }
    foreach (array_chunk($inserts, 150) as $batch) {
        installationRequire(deploymentDataQuery($db, $table)->insert($batch), 'write failed '.$table);
    }

    $after = publicationRead($db, $table, $meta);
    $bindings = [];
    foreach ($rows as $id => $row) {
        installationRequire(isset($after[$id]), 'missing after write '.$table);
        $diff = publicationDifference($row, $after[$id], $table, $paired['candidate']);
        installationRequire(! $diff, 'different after write '.$table.' '.implode(' ', $diff));
        $hash = publicationFingerprint($after[$id]);
        if (($known[$id] ?? null) !== $hash) {
            $bindings[] = $links + ['source_key' => $id, 'target_key' => $id, 'field_hashes' => $hash];
        }
    }
    foreach (array_chunk($bindings, 250) as $batch) {
        deploymentDataQuery($db, 'deployment_data_links')->upsert($batch, ['source', 'table_name', 'source_key'], ['field_hashes']);
    }

    return ['inserted' => count($inserts), 'updated' => $updates, 'verified' => count($rows), 'extra' => count($after) - count($rows)];
}

function publicationWrite(Connection $db, array $payload, array $schema): array
{
    $db->disableQueryLog();
    $passwords = [];
    $present = deploymentDataQuery($db, 'users')->pluck('id')->flip();
    foreach (publicationRows($payload['tables']['users'], $schema['users']) as $row) {
        if (! $present->has($row['id'])) {
            // No password or shared credential from a development account is published.
            $passwords[$row['id']] = password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT, ['cost' => 10]);
        }
    }
    $write = function () use ($db, $payload, $schema, $passwords): array {
        $totals = ['inserted' => 0, 'updated' => 0, 'verified' => 0, 'extra' => 0];
        foreach (installationOrder(array_keys($schema)) as $table) {
            try {
                $counts = publicationWriteTable($db, $table, $schema[$table], $payload['tables'][$table], $payload['paired'], $passwords);
            } catch (QueryException $failure) {
                throw new InstallationMismatch('database rejected '.$table.' '.(int) ($failure->errorInfo[1] ?? 0));
            }
            foreach ($counts as $key => $count) {
                $totals[$key] += $count;
            }
        }
        foreach ($payload['allocations'] ?? [] as $table => $mapping) {
            installationRequire(in_array($table, ['users', 'candidate_profiles', 'companies'], true), 'unknown identity');
            foreach ($mapping as $source => $target) {
                $links = deploymentDataQuery($db, 'deployment_data_links')->where([
                    'source' => 'jobboard.test:identities', 'table_name' => $table, 'source_key' => (string) $source,
                ]);
                $prior = $links->lockForUpdate()->value('target_key');
                if ($prior === null) {
                    installationRequire($links->insert(['source' => 'jobboard.test:identities', 'table_name' => $table,
                        'source_key' => (string) $source, 'target_key' => (string) $target, 'field_hashes' => '{}']), 'identity write failed');
                } else {
                    installationRequire((int) $prior === $target, 'identity changed');
                }
            }
        }
        $totals['integrity'] = deploymentMysqlIntegrity($db);

        return $totals;
    };
    $result = $db->getSchemaBuilder()->withoutForeignKeyConstraints(fn () => $db->transaction($write));
    Cache::forget(PlatformSetting::CACHE_KEY);

    return $result;
}
