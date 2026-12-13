<?php

declare(strict_types=1);

use App\Filters\BooleanSearch;
use App\Actions\CandidateProfiles\IndexProfileOccupations;
use App\Models\CandidateProfiles\Profile as DeploymentProfile;
use App\Models\JobCategories\ReferenceEntry as DeploymentReference;
use App\Models\Jobs\JobListing as DeploymentJob;
use App\Actions\Jobs\IndexAdditionalCategories;
use App\Actions\Jobs\IndexJobCertifications;
use App\Actions\Jobs\IndexSkillPriorities;
use App\Rules\Resumes\ResumeOccupation as DeploymentResumeOccupation;
use App\Models\JobCategories\Category as DeploymentCategory;
use App\Models\Jobs\JobFormDetails as DeploymentJobDetails;
use App\Rules\JobCategories\OccupationPath as DeploymentOccupationPath;
use App\Rules\Jobs\JobOccupationRules as DeploymentJobRules;
use App\Services\JobCategories\OccupationIndex as DeploymentOccupationIndex;
use Illuminate\Validation\ValidationException as DeploymentValidationException;
use App\Models\Avatars\AvatarAsset;
use App\Models\Settings\DeploymentDataLink;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Services\Companies\CompanyMedia;
use App\Services\Integrations\CareerFileStorage;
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

/**
 * Validate the active InnoDB schema, including rows loaded before constraints were attached.
 * The server returns aggregate checks only. Nullable references follow MATCH SIMPLE.
 *
 * @return array{tables: int, foreign_keys: int}
 */
function deploymentMysqlIntegrity(Connection $database): array
{
    $schema = $database->getSchemaBuilder();
    $name = $database->getDatabaseName();
    if (! in_array($database->getDriverName(), ['mysql', 'mariadb'], true) || ! $name || $database->getTablePrefix() !== '') {
        throw new RuntimeException('Unexpected deployment environment');
    }
    $tables = $schema->getTables($name);
    $checked = 0;
    foreach ($tables as $table) {
        $child = $table['name'];
        if ($table['engine'] !== 'InnoDB' || ! collect($schema->getIndexes($child))->contains('primary', true)) {
            throw new RuntimeException('MySQL schema check failed');
        }
        foreach ($schema->getForeignKeys($child) as $key) {
            $columns = $key['columns'];
            $target = $key['foreign_columns'];
            if ($key['foreign_schema'] !== $name || ! $columns || count($columns) !== count($target)) {
                throw new RuntimeException('Foreign key check failed');
            }
            $rows = deploymentDataQuery($database, $child)->useWritePdo()->whereNotNull($columns);
            $parents = deploymentDataQuery($database, $key['foreign_table'])->select($target);
            if (count($columns) === 1) {
                // This also handles a reference back to the same table without an alias.
                $rows->whereNotIn($columns[0], $parents->whereNotNull($target[0]));
            } else {
                if ($key['foreign_table'] === $child) {
                    throw new RuntimeException('Unsupported composite self reference');
                }
                foreach ($columns as $i => $column) {
                    $parents->whereColumn($parents->qualifyColumn($target[$i]), $rows->qualifyColumn($column));
                }
                $rows->whereNotExists($parents);
            }
            if ($rows->exists()) {
                throw new RuntimeException('Foreign key check failed');
            }
            $checked++;
        }
    }
    if ($checked === 0) {
        throw new RuntimeException('Foreign key check failed');
    }

    return ['tables' => count($tables), 'foreign_keys' => $checked];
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

/** @return array<string, string> Keys inside stored JSON that hold record identifiers. */
function deploymentDataJsonRelationships(): array
{
    return [
        'category_id' => 'categories', 'job_type_id' => 'job_types', 'company_id' => 'companies',
        'job_id' => 'job_listings', 'job_listing_id' => 'job_listings', 'user_id' => 'users',
        'recruiter_id' => 'users', 'required_skill_ids' => 'skills', 'preferred_skill_ids' => 'skills',
        'skill_id' => 'skills', 'department_id' => 'job_form_departments',
        'resume_version_id' => 'resume_versions',
        'category_ids'=>'categories','desired_categories'=>'categories','preferred_employment_types'=>'job_types',
        'job_type_ids'=>'job_types','employment_type_id'=>'job_types','preferred_industries'=>'reference_entries',
        'industry_ids'=>'reference_entries','subcategory_id'=>'reference_entries','profession_id'=>'reference_entries','specialization_id'=>'reference_entries',
        'additional_category_ids'=>'categories','required_certification_ids'=>'reference_entries','preferred_certification_ids'=>'reference_entries',
    ];
}

/** @return array<string, array<string, string>> Identifier columns that have no database foreign key. */
function deploymentDataLooseReferences(): array
{
    return [
        'job_form_departments' => ['parent_id' => 'job_form_departments', 'location_id' => 'company_offices'],
        'job_listings' => ['company_office_id' => 'company_offices'],
        'company_members' => ['location_id' => 'company_offices'],
    ];
}

/** @return array<string, list<string>> Catalogs the target installs itself: only differing rows travel. */
function deploymentCatalogIdentities(): array
{
    return [
        'skills' => ['name'],
        'reference_entries' => ['kind', 'code'],
        'occupation_reference_links' => ['occupation_id', 'kind', 'reference_id'],
        'reference_source_records' => ['uri'],
    ];
}

/** Rows that point to a parent in the same set follow it. */
function deploymentDataParentsFirst(array $rows): array
{
    $parents = [];
    foreach ($rows as $row) {
        if (isset($row['id'])) {
            $parents[$row['id']] = $row['parent_id'] ?? null;
        }
    }
    if (array_filter($parents, static fn (mixed $parent): bool => $parent !== null) === []) {
        return $rows;
    }
    $depth = static function (array $row) use ($parents): int {
        $level = 0;
        for ($parent = $row['parent_id'] ?? null; $parent !== null && $level <= count($parents); $parent = $parents[$parent] ?? null) {
            $level++;
        }

        return $level;
    };
    usort($rows, static fn (array $left, array $right): int => [$depth($left), $left['id']] <=> [$depth($right), $right['id']]);

    return $rows;
}

function deploymentDataJsonReferences(array $data, array $ids): array
{
    $relationships = deploymentDataJsonRelationships();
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

function deploymentAccountPreferences(string $input, ?string $server = null): string
{
    $private = array_flip(['search_digest', 'search_digest_since', 'search_digest_address']);
    $data = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
    $local = $server === null ? [] : json_decode($server, true, flags: JSON_THROW_ON_ERROR);

    return deploymentDataJson(array_diff_key($data, $private) + array_intersect_key($local, $private));
}

function deploymentDataRow(string $table, array $row, array $references, array $ids): array
{
    if ($table === 'user_settings' && isset($row['data'])) {
        $row['data'] = deploymentAccountPreferences($row['data']);
    }
    $sourceCompany = $row['company_id'] ?? null;
    foreach ($references as $reference) {
        foreach ($reference['columns'] as $index => $column) {
            if (isset($row[$column]) && $reference['foreign_columns'][$index] === 'id') {
                $row[$column] = deploymentDataForeignId($ids, $reference['foreign_table'], $row[$column]);
            }
        }
    }
    foreach (deploymentDataLooseReferences()[$table] ?? [] as $column => $target) {
        if (isset($row[$column])) {
            $row[$column] = deploymentDataForeignId($ids, $target, $row[$column]);
        }
    }
    if ($table === 'company_offices' && isset($row['facility_ids'])) {
        $facilities = json_decode($row['facility_ids'], true, flags: JSON_THROW_ON_ERROR);
        if (is_array($facilities) && $facilities !== []) {
            $mapped = array_map(static fn (mixed $id): int => (int) deploymentDataForeignId($ids, 'reference_entries', $id), $facilities);
            if ($mapped !== array_map(intval(...), $facilities)) {
                $row['facility_ids'] = deploymentDataJson($mapped);
            }
        }
    }
    if ($table === 'company_profiles' && isset($row['media_metadata'])) {
        $metadata = json_decode($row['media_metadata'], true, flags: JSON_THROW_ON_ERROR);
        $changed = false;
        foreach (is_array($metadata) ? $metadata : [] as $file => $details) {
            foreach (['location_id' => 'company_offices', 'department_id' => 'job_form_departments'] as $field => $target) {
                if (isset($details[$field])) {
                    $id = deploymentDataForeignId($ids, $target, $details[$field]);
                    $changed = $changed || (string) $id !== (string) $details[$field];
                    $metadata[$file][$field] = (int) $id;
                }
            }
        }
        if ($changed) {
            $row['media_metadata'] = deploymentDataJson($metadata);
        }
    }
    if ($table === 'recruitment_notification_reads') {
        $subject = ['application' => 'applications', 'task' => 'recruitment_tasks'][$row['source'] ?? ''] ?? null;
        if ($subject === null) {
            throw new DeploymentDataConflict('notification-source');
        }
        $row['source_id'] = deploymentDataForeignId($ids, $subject, $row['source_id']);
        $row['notification_key'] = $row['source'].'-'.$row['source_id'];
    }
    if ($table === 'company_documents') {
        // The stored folder carries the company identifier, which may differ on the server.
        if (! preg_match('~^company-documents/'.(int) $sourceCompany.'/([^/]+)$~D', $row['path'], $match)) {
            throw new DeploymentDataConflict('document-owner');
        }
        $row['path'] = 'company-documents/'.$row['company_id'].'/'.$match[1];
    }
    if ($table === 'reference_entries' && isset($row['native_id'])) {
        $native = ['categories' => 'categories', 'employment_types' => 'job_types', 'skills' => 'skills'][$row['kind']] ?? null;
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
    if ($table === 'candidate_profiles' && isset($row['data'])) {
        $attributes = DeploymentProfile::directoryAttributes(json_decode($row['data'], true, flags: JSON_THROW_ON_ERROR));
        $row = array_replace($row, (new DeploymentProfile)->forceFill($attributes)->getAttributes());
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
            'App\\Models\\Candidate\\Profile' => 'candidate_profiles',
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
    if ($table === 'company_documents' || $table === 'company_verification_documents') {
        $pattern = $table === 'company_documents'
            ? '~^company-documents/[0-9]+/[A-Za-z0-9_-]+(?:\.[A-Za-z0-9]+)+$~D'
            : '~^company-verification/[A-Za-z0-9_-]+(?:\.[A-Za-z0-9]+)*$~D';
        if (! preg_match($pattern, $row['path'] ?? '')) {
            throw new DeploymentDataConflict('document-path');
        }

        return [$row['path']];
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
    if ($table === 'candidate_profiles') {
        $profile = json_decode($row['data'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $cover = $profile['cover_file'] ?? null;
        if ($cover !== null && ! CareerFileStorage::isCoverPath($cover['path'] ?? null)) {
            throw new DeploymentDataConflict('cover-path');
        }

        return array_values(array_filter([$profile['avatar_path'] ?? null, $cover['path'] ?? null]));
    }
    $path = match ($table) {
        'companies' => str_starts_with($row['logo'] ?? '', '/api/v1/public/company-media/')
            ? substr($row['logo'], strlen('/api/v1/public/')) : null,
        'message_attachments' => $row['storage_path'] ?? null,
        'applications' => $row['resume_path'] ?? null,
        'resume_versions' => $row['path'] ?? null,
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
        $sourcePath = match (true) {
            $sourceCompany !== null && str_starts_with($path, 'company-media/') => CompanyMedia::path($sourceCompany, basename($path)),
            $sourceCompany !== null && str_starts_with($path, 'company-documents/') => 'company-documents/'.$sourceCompany.'/'.basename($path),
            default => $path,
        };
        $value = isset($files[$sourcePath]) ? base64_decode($files[$sourcePath], true) : null;
        if ($table === 'candidate_profiles' && CareerFileStorage::isCoverPath($path)) {
            $asset = json_decode($row['data'], true, flags: JSON_THROW_ON_ERROR)['cover_file'];
            $bytes = $value ?? (is_file($target) ? file_get_contents($target) : false);
            if (! is_string($bytes) || ! hash_equals($asset['sha256'] ?? '', hash('sha256', $bytes))
                || strlen($bytes) !== ($asset['size_bytes'] ?? null)
                || ($asset['mime'] ?? null) !== 'image/webp'
                || (@getimagesizefromstring($bytes)['mime'] ?? null) !== 'image/webp') {
                throw new DeploymentDataConflict('media-checksum');
            }
        }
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
        // Publish complete files only: a request stopped midway must not leave a partial file under the real name.
        $partial = $target.'.part-'.bin2hex(random_bytes(8));
        $handle = fopen($partial, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Could not write deployment data file');
        }
        $size = fwrite($handle, $value);
        fclose($handle);
        chmod($partial, 0600);
        if ($size !== strlen($value)) {
            unlink($partial);
            throw new RuntimeException('Could not write deployment data file');
        }
        if (file_exists($target)) {
            unlink($partial);
            throw new DeploymentDataConflict('file-created-concurrently');
        }
        if (! rename($partial, $target)) {
            unlink($partial);
            throw new RuntimeException('Could not write deployment data file');
        }
        $written[] = $target;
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
    // Identifiers mapped by earlier requests of the same transfer.
    foreach ($payload['ids'] ?? [] as $table => $map) {
        if (! isset($registry[$table]) || ! is_array($map)) {
            throw new RuntimeException('Invalid deployment data payload');
        }
        foreach ($map as $local => $target) {
            $ids[$table][(string) $local] = (int) $target;
        }
    }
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
    // MySQL enforces references at each write. The finish request also verifies existing rows.
    $constraints = match ($database->getDriverName()) {
        'sqlite' => $database->getConfig('foreign_key_constraints'),
        'mysql', 'mariadb' => $database->getSchemaBuilder()->enableForeignKeyConstraints(),
        default => false,
    };
    if (! $constraints) {
        throw new RuntimeException('Foreign key check failed');
    }
    // Unchanged catalog records are found by their natural key and are never written.
    foreach ($payload['lookups'] ?? [] as $table => $records) {
        $identity = deploymentCatalogIdentities()[$table] ?? throw new RuntimeException('Invalid deployment data payload');
        foreach ($records as $record) {
            $found = deploymentDataSelect($database, $table, array_intersect_key($record, array_flip($identity)))
                ?? throw new RuntimeException('Catalog entry missing');
            $ids[$table][(string) $record['id']] = $found['id'];
        }
    }
    $schema = $database->getSchemaBuilder();
    $result = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'conflicts' => 0, 'details' => []];
    $mapped = [];
    $written = [];
    try {
        $database->transaction(function () use ($database, $schema, $registry, $payload, $storage, $source, &$ids, &$mapped, &$result, &$written, &$rowWrites): void {
            $updatedJobs = [];
            $jobsWithSkillUpdates = [];
            foreach ($registry as $table => $identity) {
                $rows = $payload['tables'][$table] ?? [];
                if (! $rows) {
                    continue;
                }
                $rows = deploymentDataParentsFirst($rows);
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
                                'company_profiles', 'company_documents' => (int) $sourceRow['company_id'],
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
                                if ($table === 'reference_entries' && in_array($row['kind'],DeploymentOccupationIndex::KINDS,true)) {
                                    $entry = (new DeploymentReference)->setConnection($database->getName());
                                    $entry->timestamps = false;
                                    $entry->forceFill($values)->save();
                                    $key['id'] = $entry->getKey();
                                } elseif ($primary === ['id'] && ! isset($key['id'])) {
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
                                    $consent = $table === 'user_settings' && $column === 'data';
                                    $stored = $consent ? deploymentAccountPreferences($remote[$column]) : $remote[$column];
                                    $current = hash('sha256', deploymentDataJson($stored));
                                    [$previousLocal, $previousServer] = $base[$column] ?? [null, null];
                                    if ($local === $current) {
                                        $base[$column] = [$local, $current];
                                    } elseif (($local !== $previousLocal && $current === $previousServer)
                                        || ($previousLocal === null && $remote[$column] === null)
                                        // Accounts sent before this flag existed still hold its default. It is only raised,
                                        // and never again after both sides have agreed, so a later server edit stays.
                                        || ($table === 'users' && $column === 'is_demo' && $value && ! $remote[$column]
                                            && ($previousLocal === null || $current === $previousServer))) {
                                        $changes[$column] = $consent ? deploymentAccountPreferences($value, $remote[$column]) : $value;
                                        $base[$column] = [$local, $local];
                                    } elseif ($previousLocal === null) {
                                        $base[$column] = [$local, $current];
                                    } elseif ($local !== $previousLocal) {
                                        $result['conflicts']++;
                                        $result['details'][] = ['table' => $table, 'record' => $key, 'field' => $column, 'reason' => 'server-edit'];
                                    }
                                }
                                if ($table === 'candidate_profiles') {
                                    $derived = DeploymentProfile::directoryAttributes(json_decode($changes['data'] ?? $remote['data'] ?? '{}', true, flags: JSON_THROW_ON_ERROR));
                                    $changes = array_diff_key($changes, $derived);
                                    if (isset($changes['data'])) {
                                        $changes += (new DeploymentProfile)->forceFill($derived)->getAttributes();
                                    }
                                }
                                deploymentDataWriteFiles($table, array_replace($remote, $changes), $payload['files'] ?? [], $storage, $rowWrites, $sourceCompany);
                                if ($changes && $table === 'reference_entries' && in_array($remote['kind'],DeploymentOccupationIndex::KINDS,true)) {
                                    $entry = DeploymentReference::on($database->getName())->where($key)->firstOrFail();
                                    $entry->timestamps = false;
                                    $entry->forceFill($changes)->save();
                                } elseif ($changes) {
                                    deploymentDataQuery($database, $table)->where($key)->update(deploymentReferenceSearchTerms($table, $changes));
                                }
                                $status = $changes ? 'updated' : 'unchanged';
                            }
                            if ($status !== 'unchanged') {
                                deploymentCheckOccupations($database,$table,$key,$remote === null ? $row : array_replace($remote,$changes));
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
                        if ($status === 'updated' && $table === 'job_listings') {
                            $updatedJobs[] = $key['id'];
                        }
                        if ($status !== 'unchanged' && $table === 'job_skill') {
                            $jobId = deploymentDataForeignId($ids, 'job_listings', $sourceRow['job_listing_id']);
                            $jobsWithSkillUpdates[$jobId] = true;
                        }
                        array_push($written, ...$rowWrites);
                        $rowWrites = [];
                        if (isset($sourceRow['id'], $key['id'])) {
                            $ids[$table][(string) $sourceRow['id']] = $key['id'];
                            $mapped[$table][(string) $sourceRow['id']] = $key['id'];
                        }
                    } catch (DeploymentDataConflict|QueryException|DeploymentValidationException $error) {
                        foreach ($rowWrites as $path) {
                            unlink($path);
                        }
                        if ($error instanceof QueryException && ($error->errorInfo[0] ?? '') !== '23000') {
                            throw $error;
                        }
                        $result['conflicts']++;
                        $result['details'][] = ['table' => $table, 'record' => $localKey, 'reason' => $error instanceof DeploymentValidationException ? 'occupation-path' : ($error instanceof QueryException ? 'constraint' : $error->getMessage())];
                    }
                }
            }
            // The transfer groups this entire aggregate into one request. A concurrent edit can
            // still leave one side unchanged. Reject the transaction before exposing a split path.
            if (($updatedJobs || $jobsWithSkillUpdates) && $schema->hasTable((new DeploymentJobDetails)->getTable())) {
                $changed = array_unique([...$updatedJobs, ...array_keys($jobsWithSkillUpdates)]);
                DeploymentJobDetails::on($database->getName())->whereKey($changed)->with('job:id,category_id')
                    ->chunkById(100, static function ($forms) use ($jobsWithSkillUpdates): void {
                        foreach ($forms as $form) {
                            $data = $form->data ?? [];
                            $categoryId = $form->job->category_id;
                            if (isset($data['category_id']) && (int) $data['category_id'] !== $categoryId) {
                                throw new DeploymentDataConflict('occupation-category');
                            }
                            if (isset($data['profession_id']) || isset($data['subcategory_id']) || ! empty($data['additional_category_ids'])) {
                                $data['category_id'] = $categoryId;
                                $errors = [];
                                DeploymentJobRules::validate($data, $errors);
                                if ($errors) {
                                    throw new DeploymentDataConflict('occupation-path');
                                }
                            }
                            if (isset($jobsWithSkillUpdates[$form->getKey()])) {
                                app(IndexSkillPriorities::class)->execute($form, true);
                            }
                        }
                    });
            }
            if ($database->getDriverName() === 'sqlite' && SqliteForeignKeyViolation::on($database->getName())->exists()) {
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

    return $result + ['ids' => $mapped];
}

/**
 * Validate after foreign keys have been mapped and remote edits reconciled.
 * A conflict aborts just this row's transaction, including its derived indexes.
 */
function deploymentCheckOccupations(Connection $database, string $table, array $key, array $row): void
{
    $column = match ($table) {
        'candidate_profiles','candidate_profile_entries','job_form_drafts','job_form_details'=>'data',
        'resume_versions' => 'content',
        'candidate_saved_searches'=>'filters',
        'resume_alerts'=>'search_criteria',
        default=>null,
    };
    if (!$column || !isset($row[$column])) {
        return;
    }
    $values = json_decode($row[$column],true,flags:JSON_THROW_ON_ERROR);
    if (!is_array($values)) {
        throw new DeploymentDataConflict('invalid-data');
    }
    if ($table === 'resume_versions') {
        DeploymentResumeOccupation::resolve($values);

        return;
    }
    if (isset($values['category_key']) || isset($values['subcategory_code']) || isset($values['profession_code'])) {
        DeploymentOccupationPath::codes($values);
        DeploymentOccupationPath::resolve($values);
    }
    if ($table === 'candidate_profiles') {
        $profile = DeploymentProfile::on($database->getName())->where($key)->firstOrFail();
        $desired = $values['job_preferences'] ?? [];
        foreach (['professions'=>[...($values['additional_profession_codes'] ?? []),...($desired['desired_profession_codes'] ?? [])],
            'subcategories'=>$desired['desired_subcategory_codes'] ?? []] as $kind=>$codes) {
            if ($codes && DeploymentReference::on($database->getName())->where('kind',$kind)->whereIn('code',$codes)
                ->where('active',true)->withoutInactiveAncestors()->count() !== count(array_unique($codes))) {
                throw new DeploymentDataConflict('unavailable-occupation');
            }
        }
        app(IndexProfileOccupations::class)->execute($profile,true);
    }
    if ($table === 'job_form_details') {
        $category = DeploymentJob::on($database->getName())->whereKey($row['job_id'])->value('category_id');
        if (isset($values['category_id']) && (string)$category !== (string)$values['category_id']) {
            throw new DeploymentDataConflict('occupation-category');
        }
        $values['category_id'] = $category;
    }
    $structured = ! empty($values['additional_category_ids']) || ! empty($values['required_certification_ids'])
        || ! empty($values['preferred_certification_ids']) || isset($values['category_id']) || isset($values['subcategory_id'])
        || isset($values['profession_id']) || isset($values['specialization_id']);
    if (! $structured && $table !== 'job_form_details') {
        return;
    }
    $form = DeploymentOccupationPath::resolve($values);
    if (isset($form['category_id']) && ! DeploymentCategory::on($database->getName())
        ->visibleForDiscovery()->whereKey($form['category_id'])->exists()) {
        throw new DeploymentDataConflict('occupation-category');
    }
    $errors = [];
    DeploymentJobRules::validate($form,$errors);
    if ($errors) {
        throw new DeploymentDataConflict('occupation-path');
    }
    if ($table === 'job_form_details') {
        $details = DeploymentJobDetails::on($database->getName())->where($key)->firstOrFail();
        app(IndexAdditionalCategories::class)->execute($details, true);
        app(IndexJobCertifications::class)->execute($details, true);
        app(IndexSkillPriorities::class)->execute($details, true);
    }
}

function deploymentReferenceSearchTerms(string $table, array $values): array
{
    if ($table === 'reference_entries' && array_key_exists('labels', $values)) {
        $values['search_terms'] = ReferenceSearchTerms::flatten(json_decode($values['labels'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) ?? []);
    }

    return $values;
}
