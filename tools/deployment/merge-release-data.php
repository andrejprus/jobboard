<?php

declare(strict_types=1);

use App\Filters\BooleanSearch;
use App\Models\Avatars\AvatarAsset;
use App\Models\Settings\DeploymentDataLink;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Services\Companies\CompanyMedia;
use App\Support\Settings\ReferenceSearchTerms;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

final class DeploymentDataConflict extends RuntimeException {}

function deploymentDataJson(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
}

/** @return Builder<Model> */
function deploymentDataQuery(Connection $database, string $table): Builder
{
    if (! preg_match('/^[a-z][a-z0-9_]*$/D', $table)) {
        throw new RuntimeException('Invalid deployment data identifier');
    }

    return (new class extends Model
    {
        public $timestamps = false;
    })->setConnection($database->getName())->setTable($table)->newQuery();
}

function deploymentDataSelect(Connection $database, string $table, array $key): ?array
{
    return deploymentDataQuery($database, $table)->where($key)->first()?->getAttributes();
}

function deploymentDataForeignId(array $ids, string $table, mixed $value): mixed
{
    if ($value === null || $value === '') {
        return $value;
    }
    if (! isset($ids[$table][(string) $value])) {
        throw new DeploymentDataConflict('related-record:'.$table);
    }

    return $ids[$table][(string) $value];
}

function deploymentDataJsonReferences(array $data, array $ids): array
{
    $relationships = [
        'category_id' => 'categories', 'job_type_id' => 'job_types', 'company_id' => 'companies',
        'job_id' => 'job_listings', 'job_listing_id' => 'job_listings', 'user_id' => 'users',
        'recruiter_id' => 'users', 'required_skill_ids' => 'skills', 'preferred_skill_ids' => 'skills',
        'department_id' => 'job_form_departments',
        'resume_version_id' => 'resume_versions',
    ];
    foreach ($data as $key => $value) {
        if (isset($relationships[$key])) {
            $table = $relationships[$key];
            $data[$key] = is_array($value)
                ? array_map(fn ($id) => deploymentDataForeignId($ids, $table, $id), $value)
                : deploymentDataForeignId($ids, $table, $value);
        } elseif (is_array($value)) {
            $data[$key] = deploymentDataJsonReferences($value, $ids);
        }
    }

    return $data;
}

function deploymentDataRow(string $table, array $row, array $references, array $ids): array
{
    $sourceCompany = $row['company_id'] ?? null;
    foreach ($references as $reference) {
        foreach ($reference['columns'] as $index => $column) {
            if (isset($row[$column]) && $reference['foreign_columns'][$index] === 'id') {
                $row[$column] = deploymentDataForeignId($ids, $reference['foreign_table'], $row[$column]);
            }
        }
    }
    if ($table === 'reference_entries' && isset($row['native_id'])) {
        $native = ['categories' => 'categories', 'employment_types' => 'job_types'][$row['kind']] ?? null;
        if ($native !== null) {
            $row['native_id'] = deploymentDataForeignId($ids, $native, $row['native_id']);
        }
    }
    if ($table === 'candidate_activity_events' && isset($row['subject_id'])) {
        $reference = match ($row['kind']) {
            'profile_view' => 'users', 'application_invite' => 'job_listings',
            'resume_view', 'resume_download' => 'resume_versions',
            default => throw new DeploymentDataConflict('activity-subject'),
        };
        $row['subject_id'] = deploymentDataForeignId($ids, $reference, $row['subject_id']);
    }
    $fields = match ($table) {
        'candidate_profiles', 'candidate_profile_entries', 'job_form_drafts', 'job_form_details' => ['data'],
        'candidate_saved_searches' => ['filters'],
        'resume_alerts' => ['search_criteria'],
        default => [],
    };
    foreach ($fields as $column) {
        if (isset($row[$column])) {
            $old = json_decode($row[$column], true, flags: JSON_THROW_ON_ERROR);
            $new = is_array($old) ? deploymentDataJsonReferences($old, $ids) : $old;
            if ($old !== $new) {
                $row[$column] = deploymentDataJson($new);
            }
        }
    }
    if ($table === 'users') {
        if (! in_array($row['role'] ?? '', ['employer', 'seeker'], true) || ! empty($row['is_admin']) || ! empty($row['account_deleted_at'])) {
            throw new DeploymentDataConflict('privileged-account');
        }
        $row = array_diff_key($row, array_flip([
            'password', 'is_admin', 'admin_level', 'remember_token', 'last_login_at', 'email_verified_at',
            'blocked_reason', 'blocked_at', 'account_deleted_at', 'two_factor_secret', 'two_factor_recovery_codes',
            'two_factor_last_step', 'two_factor_confirmed_at', 'two_factor_version',
        ]));
        if (isset($row['avatar_asset_id'])) {
            $row['avatar_asset_id'] = deploymentDataForeignId($ids, 'avatar_assets', $row['avatar_asset_id']);
        }
    }
    if ($table === 'media_attachments') {
        $parent = match ($row['attachable_type']) {
            'App\\Models\\JobListing' => 'job_listings',
            'App\\Models\\Category' => 'categories',
            'App\\Models\\City' => 'cities',
            default => throw new DeploymentDataConflict('unsupported-media-owner'),
        };
        $row['attachable_id'] = deploymentDataForeignId($ids, $parent, $row['attachable_id']);
    }
    if ($table === 'company_profiles') {
        foreach (['cover_url', 'office_photos'] as $field) {
            if (! empty($row[$field])) {
                if ($field === 'office_photos') {
                    $photos = json_decode($row[$field], true, flags: JSON_THROW_ON_ERROR);
                    $row[$field] = deploymentDataJson(array_map(fn ($url) => deploymentCompanyUrl($url, $sourceCompany, $row['company_id']), $photos));
                } else {
                    $row[$field] = deploymentCompanyUrl($row[$field], $sourceCompany, $row['company_id']);
                }
            }
        }
    }
    if ($table === 'managed_languages') {
        unset($row['is_default']);
    }

    return $row;
}

function deploymentCompanyUrl(string $url, int $source, int $target): string
{
    $prefix = '/api/v1/public/company-media/';
    if (! str_starts_with($url, $prefix)) {
        return $url;
    }
    if (! preg_match('~^'.preg_quote($prefix.$source.'/', '~').'('.CompanyMedia::FILE_PATTERN.')$~D', $url, $match)) {
        throw new DeploymentDataConflict('company-media-owner');
    }

    return $prefix.$target.'/'.$match[1];
}

function deploymentDataFiles(string $table, array $row): array
{
    if ($table === 'media_assets') {
        $path = $row['path'];
        if ($path !== 'studio-media/'.$row['sha256'].'.webp'
            && ! preg_match('~^library-images/[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\.webp$~D', $path)) {
            throw new DeploymentDataConflict('media-path');
        }

        return [$path];
    }
    if ($table === 'company_profiles') {
        $paths = [];
        foreach (array_keys(json_decode($row['media'] ?? '{}', true, flags: JSON_THROW_ON_ERROR)) as $file) {
            if (! preg_match('~^'.CompanyMedia::FILE_PATTERN.'$~D', $file)) {
                throw new DeploymentDataConflict('company-media-name');
            }
            $paths[] = CompanyMedia::path($row['company_id'], $file);
        }

        return $paths;
    }
    $path = match ($table) {
        'companies' => str_starts_with($row['logo'] ?? '', '/api/v1/public/company-media/')
            ? substr($row['logo'], strlen('/api/v1/public/')) : null,
        'message_attachments' => $row['storage_path'] ?? null,
        'applications' => $row['resume_path'] ?? null,
        'resume_versions' => $row['path'] ?? null,
        'candidate_profiles' => json_decode($row['data'] ?? '{}', true, flags: JSON_THROW_ON_ERROR)['avatar_path'] ?? null,
        default => null,
    };

    return is_string($path) && $path !== '' ? [$path] : [];
}

function deploymentDataWriteFiles(string $table, array $row, array $files, string $storage, array &$written, ?int $sourceCompany = null): void
{
    foreach (deploymentDataFiles($table, $row) as $path) {
        if (! preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_./-]*$~D', $path) || array_intersect(['', '.', '..'], explode('/', $path))) {
            throw new DeploymentDataConflict('file-path');
        }
        $target = $storage.'/'.$path;
        $directory = $storage;
        foreach (array_slice(explode('/', $path), 0, -1) as $part) {
            $directory .= '/'.$part;
            if (is_link($directory) || (file_exists($directory) && ! is_dir($directory))) {
                throw new DeploymentDataConflict('file-directory');
            }
        }
        if (is_link($target)) {
            throw new DeploymentDataConflict('file-symlink');
        }
        $sourcePath = $sourceCompany !== null && str_starts_with($path, 'company-media/')
            ? CompanyMedia::path($sourceCompany, basename($path)) : $path;
        $value = isset($files[$sourcePath]) ? base64_decode($files[$sourcePath], true) : null;
        if ($table === 'media_assets') {
            $checksum = is_string($value) ? hash('sha256', $value) : (is_file($target) ? hash_file('sha256', $target) : '');
            if (! hash_equals($row['sha256'], $checksum)) {
                throw new DeploymentDataConflict('media-checksum');
            }
        }
        if (is_file($target)) {
            if ($value !== null && ($value === false || ! hash_equals(hash_file('sha256', $target), hash('sha256', $value)))) {
                throw new DeploymentDataConflict('file-content');
            }

            continue;
        }
        if ($value === null || $value === false) {
            throw new DeploymentDataConflict('missing-file');
        }
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create deployment data directory');
        }
        $handle = fopen($target, 'xb');
        if ($handle === false) {
            throw new DeploymentDataConflict('file-created-concurrently');
        }
        $written[] = $target;
        $size = fwrite($handle, $value);
        fclose($handle);
        chmod($target, 0600);
        if ($size !== strlen($value)) {
            throw new RuntimeException('Could not write deployment data file');
        }
    }
}

function mergeDeploymentData(Connection $database, array $payload, string $storage, ?array $registry = null): array
{
    $registry ??= json_decode(file_get_contents(__DIR__.'/data-sync-tables.json'), true, flags: JSON_THROW_ON_ERROR);
    $source = $payload['source'] ?? '';
    if (! is_string($source) || ! preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $source) || ! is_array($payload['tables'] ?? null)) {
        throw new RuntimeException('Invalid deployment data payload');
    }
    $ids = [];
    if ($avatars = $payload['avatars'] ?? []) {
        $assets = AvatarAsset::on($database->getName())->whereIn('sha256', array_column($avatars, 'sha256'))->pluck('id', 'sha256');
        foreach ($avatars as $avatar) {
            $ids['avatar_assets'][(string) $avatar['id']] = $assets->get($avatar['sha256'])
                ?? throw new RuntimeException('Avatar catalog mismatch');
        }
    }
    foreach (($payload['geography'] ?? []) as $table => $records) {
        if (! in_array($table, ['countries', 'regions', 'cities'], true)) {
            throw new RuntimeException('Invalid geography table');
        }
        foreach ($records as $record) {
            if (deploymentDataSelect($database, $table, $record) === null) {
                throw new RuntimeException('Geography references require a versioned update');
            }
            $ids[$table][(string) $record['id']] = $record['id'];
        }
    }
    if (! $database->getConfig('foreign_key_constraints')) {
        throw new RuntimeException('Foreign key check failed');
    }
    $schema = $database->getSchemaBuilder();
    $result = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'conflicts' => 0, 'details' => []];
    $written = [];
    try {
        $database->transaction(function () use ($database, $schema, $registry, $payload, $storage, $source, &$ids, &$result, &$written, &$rowWrites): void {
            foreach ($registry as $table => $identity) {
                $rows = $payload['tables'][$table] ?? [];
                if (! $rows) {
                    continue;
                }
                if ($table === 'reference_entries') {
                    usort($rows, fn ($left, $right) => [$left['parent_id'] !== null, $left['id']] <=> [$right['parent_id'] !== null, $right['id']]);
                }
                $columns = $schema->getColumns($table);
                $primary = collect($schema->getIndexes($table))->firstWhere('primary', true)['columns'] ?? [];
                $allowed = array_fill_keys(array_column($columns, 'name'), true);
                $generated = array_column(array_filter($columns, fn (array $column): bool => $column['generation'] !== null), 'name');
                $references = $schema->getForeignKeys($table);
                if (! $primary) {
                    throw new RuntimeException('Deployment schema mismatch for '.$table);
                }
                foreach ($rows as $sourceRow) {
                    if (array_diff_key($sourceRow, $allowed)) {
                        throw new RuntimeException('Deployment schema mismatch for '.$table);
                    }
                    $sourceRow = array_diff_key($sourceRow, array_flip($generated));
                    $localKey = array_intersect_key($sourceRow, array_flip($primary));
                    $map = deploymentDataJson($localKey + (isset($sourceRow['created_at']) ? ['created_at' => $sourceRow['created_at']] : []));
                    $identityKey = ['source' => $source, 'table_name' => $table, 'source_key' => $map];
                    $links = DeploymentDataLink::on($database->getName());
                    $link = (clone $links)->where($identityKey)->first()?->getAttributes();
                    $rowWrites = [];
                    try {
                        [$status, $key] = $database->transaction(function () use ($database, $links, $identityKey, $sourceRow, $references,
                            $ids, $link, $identity, $primary, $table, $payload, $storage, &$rowWrites, &$result): array {
                            $row = deploymentDataRow($table, $sourceRow, $references, $ids);
                            if ($table === 'reference_entries') {
                                unset($row['search_terms']);
                            }
                            $key = $link ? json_decode($link['target_key'], true, flags: JSON_THROW_ON_ERROR) : [];
                            $base = $link ? json_decode($link['field_hashes'], true, flags: JSON_THROW_ON_ERROR) : [];
                            $sourceCompany = match ($table) {
                                'company_profiles' => (int) $sourceRow['company_id'],
                                'companies' => (int) $sourceRow['id'],
                                default => null,
                            };
                            $remote = $key ? deploymentDataSelect($database, $table, $key) : null;
                            if ($link && ! $remote) {
                                throw new DeploymentDataConflict('deleted-on-server');
                            }
                            if (! $link && $identity) {
                                $remote = deploymentDataSelect($database, $table, array_intersect_key($row, array_flip($identity)));
                            }
                            if (! $remote) {
                                if ($primary === ['id'] && deploymentDataSelect($database, $table, ['id' => $row['id']])) {
                                    unset($row['id']);
                                }
                                if ($table === 'users') {
                                    $matchingEmail = deploymentDataQuery($database, $table);
                                    BooleanSearch::whereCaseInsensitiveEquals($matchingEmail, 'email', $row['email']);
                                    if ($matchingEmail->exists()) {
                                        throw new DeploymentDataConflict('existing-account');
                                    }
                                    $row['password'] = password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
                                }
                                $key = array_intersect_key($row, array_flip($primary));
                                $insert = deploymentDataQuery($database, $table);
                                $values = deploymentReferenceSearchTerms($table, $row);
                                if ($primary === ['id'] && ! isset($key['id'])) {
                                    $key['id'] = $insert->insertGetId($values);
                                } else {
                                    $insert->insert($values);
                                }
                                if ($table === 'companies' && filled($row['logo'] ?? null)) {
                                    $row['logo'] = deploymentCompanyUrl($row['logo'], $sourceCompany, $key['id']);
                                    deploymentDataQuery($database, $table)->where($key)->update(['logo' => $row['logo']]);
                                }
                                deploymentDataWriteFiles($table, $row, $payload['files'] ?? [], $storage, $rowWrites, $sourceCompany);
                                $base = array_map(function ($value) {
                                    $hash = hash('sha256', deploymentDataJson($value));

                                    return [$hash, $hash];
                                }, $row);
                                $status = 'inserted';
                            } else {
                                $key = array_intersect_key($remote, array_flip([...$primary, 'created_at']));
                                $changes = [];
                                $immutable = [...$primary, 'created_at', 'updated_at', 'password'];
                                if ($table === 'job_listings') {
                                    $immutable[] = 'views_count';
                                }
                                if ($table === 'companies' && filled($row['logo'] ?? null)) {
                                    $row['logo'] = deploymentCompanyUrl($row['logo'], $sourceCompany, $remote['id']);
                                }
                                if ($table === 'users') {
                                    array_push($immutable, 'email', 'role');
                                }
                                foreach (array_diff_key($row, array_flip($immutable)) as $column => $value) {
                                    $local = hash('sha256', deploymentDataJson($value));
                                    $current = hash('sha256', deploymentDataJson($remote[$column]));
                                    [$previousLocal, $previousServer] = $base[$column] ?? [null, null];
                                    if ($local === $current) {
                                        $base[$column] = [$local, $current];
                                    } elseif (($local !== $previousLocal && $current === $previousServer)
                                        || ($previousLocal === null && $remote[$column] === null)) {
                                        $changes[$column] = $value;
                                        $base[$column] = [$local, $local];
                                    } elseif ($previousLocal === null) {
                                        $base[$column] = [$local, $current];
                                    } elseif ($local !== $previousLocal) {
                                        $result['conflicts']++;
                                        $result['details'][] = ['table' => $table, 'record' => $key, 'field' => $column, 'reason' => 'server-edit'];
                                    }
                                }
                                deploymentDataWriteFiles($table, array_replace($remote, $changes), $payload['files'] ?? [], $storage, $rowWrites, $sourceCompany);
                                if ($changes) {
                                    deploymentDataQuery($database, $table)->where($key)->update(deploymentReferenceSearchTerms($table, $changes));
                                }
                                $status = $changes ? 'updated' : 'unchanged';
                            }
                            if ($status === 'inserted' && isset($row['created_at'])) {
                                $key['created_at'] = $row['created_at'];
                            }
                            $links->upsert([$identityKey + [
                                'target_key' => deploymentDataJson($key), 'field_hashes' => deploymentDataJson($base),
                            ]], array_keys($identityKey), ['target_key', 'field_hashes']);

                            return [$status, $key];
                        });
                        $result[$status]++;
                        array_push($written, ...$rowWrites);
                        $rowWrites = [];
                        if (isset($sourceRow['id'], $key['id'])) {
                            $ids[$table][(string) $sourceRow['id']] = $key['id'];
                        }
                    } catch (DeploymentDataConflict|QueryException $error) {
                        foreach ($rowWrites as $path) {
                            unlink($path);
                        }
                        if ($error instanceof QueryException && ($error->errorInfo[0] ?? '') !== '23000') {
                            throw $error;
                        }
                        $result['conflicts']++;
                        $result['details'][] = ['table' => $table, 'record' => $localKey, 'reason' => $error instanceof QueryException ? 'constraint' : $error->getMessage()];
                    }
                }
            }
            if (SqliteForeignKeyViolation::on($database->getName())->exists()) {
                throw new RuntimeException('Foreign key check failed');
            }
        });
    } catch (Throwable $error) {
        foreach ([...$written, ...($rowWrites ?? [])] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        throw $error;
    }

    return $result;
}

function deploymentReferenceSearchTerms(string $table, array $values): array
{
    if ($table === 'reference_entries' && array_key_exists('labels', $values)) {
        $values['search_terms'] = ReferenceSearchTerms::flatten(json_decode($values['labels'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? []);
    }

    return $values;
}
