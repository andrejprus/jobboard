<?php

declare(strict_types=1);

final class DeploymentDataConflict extends RuntimeException {}

function deploymentDataJson(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
}

function deploymentDataIdentifier(string $name): string
{
    if (! preg_match('/^[a-z][a-z0-9_]*$/D', $name)) {
        throw new RuntimeException('Invalid deployment data identifier');
    }

    return '"'.$name.'"';
}

function deploymentDataSelect(PDO $database, string $table, array $key): ?array
{
    $conditions = array_map(fn ($column) => deploymentDataIdentifier($column).' IS ?', array_keys($key));
    $statement = $database->prepare('SELECT * FROM '.deploymentDataIdentifier($table).' WHERE '.implode(' AND ', $conditions));
    $statement->execute(array_values($key));

    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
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
    foreach ($references as $reference) {
        $column = $reference['from'];
        if (isset($row[$column]) && $reference['to'] === 'id') {
            $row[$column] = deploymentDataForeignId($ids, $reference['table'], $row[$column]);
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
    }
    if ($table === 'managed_languages') {
        unset($row['is_default']);
    }

    return $row;
}

function deploymentDataFiles(string $table, array $row): array
{
    $path = match ($table) {
        'message_attachments' => $row['storage_path'] ?? null,
        'applications' => $row['resume_path'] ?? null,
        'resume_versions' => $row['path'] ?? null,
        'candidate_profiles' => json_decode($row['data'] ?? '{}', true, flags: JSON_THROW_ON_ERROR)['avatar_path'] ?? null,
        default => null,
    };

    return is_string($path) && $path !== '' ? [$path] : [];
}

function deploymentDataWriteFiles(string $table, array $row, array $files, string $storage, array &$written): void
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
        $value = isset($files[$path]) ? base64_decode($files[$path], true) : null;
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

function mergeDeploymentData(PDO $database, array $payload, string $storage, ?array $registry = null): array
{
    $registry ??= json_decode(file_get_contents(__DIR__.'/data-sync-tables.json'), true, flags: JSON_THROW_ON_ERROR);
    $source = $payload['source'] ?? '';
    if (! is_string($source) || ! preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $source) || ! is_array($payload['tables'] ?? null)) {
        throw new RuntimeException('Invalid deployment data payload');
    }
    $ids = [];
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
    $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $database->exec('PRAGMA foreign_keys = ON');
    $database->exec('PRAGMA busy_timeout = 15000');
    $links = $database->prepare('SELECT target_key, field_hashes FROM deployment_data_links WHERE source=? AND table_name=? AND source_key=?');
    $save = $database->prepare('INSERT INTO deployment_data_links(source, table_name, source_key, target_key, field_hashes) VALUES (?, ?, ?, ?, ?) ON CONFLICT(source, table_name, source_key) DO UPDATE SET target_key=excluded.target_key, field_hashes=excluded.field_hashes');
    $result = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'conflicts' => 0, 'details' => []];
    $written = [];
    $database->exec('BEGIN IMMEDIATE');
    try {
        foreach ($registry as $table => $identity) {
            $rows = $payload['tables'][$table] ?? [];
            if (! $rows) {
                continue;
            }
            if ($table === 'reference_entries') {
                usort($rows, fn ($left, $right) => [$left['parent_id'] !== null, $left['id']] <=> [$right['parent_id'] !== null, $right['id']]);
            }
            $quoted = deploymentDataIdentifier($table);
            $columns = $database->query('PRAGMA table_info('.$quoted.')')->fetchAll(PDO::FETCH_ASSOC);
            $primary = array_column(array_filter($columns, fn ($column) => $column['pk'] > 0), 'name');
            $allowed = array_fill_keys(array_column($columns, 'name'), true);
            $references = $database->query('PRAGMA foreign_key_list('.$quoted.')')->fetchAll(PDO::FETCH_ASSOC);
            if (! $primary) {
                throw new RuntimeException('Deployment schema mismatch for '.$table);
            }
            foreach ($rows as $sourceRow) {
                if (array_diff_key($sourceRow, $allowed)) {
                    throw new RuntimeException('Deployment schema mismatch for '.$table);
                }
                $localKey = array_intersect_key($sourceRow, array_flip($primary));
                $map = deploymentDataJson($localKey + (isset($sourceRow['created_at']) ? ['created_at' => $sourceRow['created_at']] : []));
                $links->execute([$source, $table, $map]);
                $link = $links->fetch(PDO::FETCH_ASSOC) ?: null;
                $rowWrites = [];
                $database->exec('SAVEPOINT deployment_row');
                try {
                    $row = deploymentDataRow($table, $sourceRow, $references, $ids);
                    $key = $link ? json_decode($link['target_key'], true, flags: JSON_THROW_ON_ERROR) : [];
                    $base = $link ? json_decode($link['field_hashes'], true, flags: JSON_THROW_ON_ERROR) : [];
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
                            $matchingEmail = $database->prepare('SELECT 1 FROM users WHERE lower(email) = lower(?)');
                            $matchingEmail->execute([$row['email']]);
                            if ($matchingEmail->fetchColumn()) {
                                throw new DeploymentDataConflict('existing-account');
                            }
                            $row['password'] = password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
                        }
                        deploymentDataWriteFiles($table, $row, $payload['files'] ?? [], $storage, $rowWrites);
                        $names = array_map('deploymentDataIdentifier', array_keys($row));
                        $database->prepare('INSERT INTO '.$quoted.' ('.implode(',', $names).') VALUES ('.implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row));
                        $key = array_intersect_key($row, array_flip($primary));
                        if ($primary === ['id'] && ! isset($key['id'])) {
                            $key['id'] = (int) $database->lastInsertId();
                        }
                        $base = array_map(function ($value) {
                            $hash = hash('sha256', deploymentDataJson($value));

                            return [$hash, $hash];
                        }, $row);
                        $status = 'inserted';
                    } else {
                        $key = array_intersect_key($remote, array_flip([...$primary, 'created_at']));
                        $changes = [];
                        $immutable = [...$primary, 'created_at', 'updated_at', 'password'];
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
                        if ($changes) {
                            deploymentDataWriteFiles($table, array_replace($remote, $changes), $payload['files'] ?? [], $storage, $rowWrites);
                            $set = array_map(fn ($column) => deploymentDataIdentifier($column).' = ?', array_keys($changes));
                            $where = array_map(fn ($column) => deploymentDataIdentifier($column).' IS ?', array_keys($key));
                            $database->prepare('UPDATE '.$quoted.' SET '.implode(',', $set).' WHERE '.implode(' AND ', $where))->execute([...array_values($changes), ...array_values($key)]);
                        }
                        $status = $changes ? 'updated' : 'unchanged';
                    }
                    if ($status === 'inserted' && isset($row['created_at'])) {
                        $key['created_at'] = $row['created_at'];
                    }
                    $save->execute([$source, $table, $map, deploymentDataJson($key), deploymentDataJson($base)]);
                    $database->exec('RELEASE deployment_row');
                    $result[$status]++;
                    array_push($written, ...$rowWrites);
                    if (isset($sourceRow['id'], $key['id'])) {
                        $ids[$table][(string) $sourceRow['id']] = $key['id'];
                    }
                } catch (DeploymentDataConflict|PDOException $error) {
                    $database->exec('ROLLBACK TO deployment_row');
                    $database->exec('RELEASE deployment_row');
                    foreach ($rowWrites as $path) {
                        unlink($path);
                    }
                    if ($error instanceof PDOException && ($error->errorInfo[0] ?? '') !== '23000') {
                        throw $error;
                    }
                    $result['conflicts']++;
                    $result['details'][] = ['table' => $table, 'record' => $localKey, 'reason' => $error instanceof PDOException ? 'constraint' : $error->getMessage()];
                }
            }
        }
        if ($database->query('PRAGMA foreign_key_check')->fetch()) {
            throw new RuntimeException('Foreign key check failed');
        }
        $database->exec('COMMIT');
    } catch (Throwable $error) {
        $database->exec('ROLLBACK');
        foreach ([...$written, ...($rowWrites ?? [])] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        throw $error;
    }

    return $result;
}
