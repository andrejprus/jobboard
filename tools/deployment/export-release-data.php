<?php

declare(strict_types=1);

use App\Models\Avatars\AvatarAsset;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Pdo\Sqlite;

require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/merge-release-data.php';

$path = realpath($argv[1] ?? '');
$baselinePath = isset($argv[2]) ? realpath($argv[2]) : null;
if ($path === false || ! is_file($path) || $baselinePath === false) {
    fwrite(STDERR, "Укажите файл SQLite для чтения.\n");
    exit(2);
}

$geo = ['country_id' => Country::class, 'region_id' => Region::class, 'city_id' => City::class];
$capsule = new Manager;
$capsule->addConnection(['driver' => 'sqlite', 'database' => $path, 'options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]]);
if ($baselinePath !== null) {
    $capsule->addConnection(['driver' => 'sqlite', 'database' => $baselinePath,
        'options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]], 'baseline');
}
$capsule->bootEloquent();
$database = $capsule->getConnection();
// A freshly installed database of this release: what the target already has in its catalogs.
$baseline = $baselinePath === null ? null : $capsule->getConnection('baseline');
$registry = json_decode(file_get_contents(__DIR__.'/data-sync-tables.json'), true, flags: JSON_THROW_ON_ERROR);
$operational = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$userSecrets = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
    'two_factor_last_step', 'two_factor_confirmed_at', 'two_factor_version'];

/** @param array<string, class-string<Model>> $geo */
function collectGeographyReferences(array $data, array $geo, array &$ids): void
{
    foreach ($data as $field => $value) {
        if (isset($geo[$field]) && (is_int($value) || is_string($value)) && ctype_digit((string) $value) && (int) $value > 0) {
            $ids[$geo[$field]][(int) $value] = true;
        } elseif (is_array($value)) {
            collectGeographyReferences($value, $geo, $ids);
        } elseif (is_string($value) && ($value[0] ?? null) !== null && in_array($value[0], ['{', '['], true)) {
            $json = json_decode($value, true);
            if (is_array($json)) {
                collectGeographyReferences($json, $geo, $ids);
            }
        }
    }
}

/** @return array<string, array<int, string>> Natural keys used to compare records across installations. */
function catalogNames(Connection $database, array $tables): array
{
    $names = [];
    foreach (['skills' => ['name'], 'categories' => ['slug'], 'job_types' => ['slug'], 'reference_entries' => ['kind', 'code']] as $table => $columns) {
        if (in_array($table, $tables, true)) {
            foreach (deploymentDataQuery($database, $table)->select(['id', ...$columns])->cursor() as $record) {
                $row = $record->getAttributes();
                $names[$table][$row['id']] = deploymentDataJson(array_map(fn (string $column) => $row[$column], $columns));
            }
        }
    }

    return $names;
}

/** @return array{string, string} Identity and content of a catalog row, independent of local identifiers. */
function catalogSignature(string $table, array $row, array $names): array
{
    unset($row['id'], $row['created_at'], $row['updated_at'], $row['search_terms']);
    if ($table === 'reference_entries') {
        $native = ['categories' => 'categories', 'employment_types' => 'job_types', 'skills' => 'skills'][$row['kind']] ?? null;
        if ($native !== null && isset($row['native_id'])) {
            $row['native_id'] = $names[$native][$row['native_id']] ?? null;
        }
    }
    foreach (['parent_id', 'occupation_id', 'reference_id'] as $column) {
        if (isset($row[$column]) && $table !== 'skills') {
            $row[$column] = $names['reference_entries'][$row[$column]] ?? null;
        }
    }
    ksort($row);
    $identity = array_map(fn (string $column) => $row[$column] ?? null, deploymentCatalogIdentities()[$table]);

    return [deploymentDataJson($identity), hash('sha256', deploymentDataJson($row))];
}

/** Collect the catalog identifiers that stored JSON points at. */
function collectCatalogReferences(array $data, array &$ids): void
{
    foreach ($data as $field => $value) {
        $table = deploymentDataJsonRelationships()[$field] ?? null;
        if (isset(deploymentCatalogIdentities()[$table ?? ''])) {
            foreach ((array) $value as $id) {
                if (ctype_digit((string) $id)) {
                    $ids[$table][(int) $id] = true;
                }
            }
        } elseif (is_array($value)) {
            collectCatalogReferences($value, $ids);
        }
    }
}

try {
    $report = $database->transaction(function () use ($database, $baseline, $registry, $operational, $geo, $userSecrets): array {
        $schema = $database->getSchemaBuilder();
        $tables = array_column($schema->getTables('main'), 'name');
        $records = $ids = $geography = $excluded = $references = $sent = $catalog = [];
        $geographyModels = [];
        foreach ($geo as $class) {
            $geographyModels[(new $class)->getTable()] = $class;
        }
        $names = $baseline === null ? [] : catalogNames($database, $tables);
        $installedNames = $baseline === null ? [] : catalogNames($baseline, $tables);
        foreach (array_intersect_key($registry, array_flip($tables)) as $table => $_) {
            $primary = collect($schema->getIndexes($table))->firstWhere('primary', true)['columns'] ?? [];
            if ($primary === []) {
                throw new RuntimeException('Deployment schema mismatch for '.$table);
            }
            $columns = array_column(array_filter($schema->getColumns($table), fn (array $column): bool => $column['generation'] === null), 'name');
            if ($table === 'users') {
                $columns = array_values(array_diff($columns, $userSecrets));
            }
            $query = deploymentDataQuery($database, $table)->select($columns);
            if ($table === 'users' && in_array('is_admin', $columns, true)) {
                $query->where('is_admin', false)->whereIn('role', ['employer', 'seeker'])->whereNull('account_deleted_at');
            }
            foreach ($primary as $column) {
                $query->orderBy($column);
            }
            if ($table === 'recruitment_notification_reads') {
                // Reads of activity and system notices point at records that stay in their installation.
                $query->whereIn('source', ['application', 'task']);
            }
            $installed = null;
            if ($baseline !== null && isset(deploymentCatalogIdentities()[$table])) {
                $installed = [];
                foreach (deploymentDataQuery($baseline, $table)->select($columns)->cursor() as $record) {
                    [$identity, $content] = catalogSignature($table, $record->getAttributes(), $installedNames);
                    $installed[$identity] = $content;
                }
            }
            $foreignKeys = $schema->getForeignKeys($table);
            $records[$table] = [];
            foreach ($query->cursor() as $record) {
                $row = $record->getAttributes();
                if ($table === 'user_settings') {
                    $row['data'] = deploymentAccountPreferences($row['data']);
                }
                if ($installed !== null) {
                    $catalog[$table]['total'] = ($catalog[$table]['total'] ?? 0) + 1;
                    [$identity, $content] = catalogSignature($table, $row, $names);
                    if (($installed[$identity] ?? null) === $content) {
                        continue;
                    }
                    $catalog[$table]['sent'] = ($catalog[$table]['sent'] ?? 0) + 1;
                }
                if ($table === 'job_form_departments' && isset($row['manager_id'])) {
                    // Managers and departments point at each other; report the field instead of dropping it silently.
                    $excluded[$table.'.manager_id'] = $table.'.manager_id';
                    $row['manager_id'] = null;
                }
                $records[$table][] = $row;
                if (isset($row['id'])) {
                    $sent[$table][(int) $row['id']] = true;
                }
                foreach ($foreignKeys as $reference) {
                    $column = $reference['columns'][0];
                    if (($reference['foreign_columns'][0] ?? null) !== 'id' || ! isset($row[$column])) {
                        continue;
                    }
                    if (isset(deploymentCatalogIdentities()[$reference['foreign_table']])) {
                        $references[$reference['foreign_table']][(int) $row[$column]] = true;
                    } elseif (isset($geographyModels[$reference['foreign_table']])) {
                        $ids[$geographyModels[$reference['foreign_table']]][(int) $row[$column]] = true;
                    }
                }
                if ($table === 'company_offices' && isset($row['facility_ids'])) {
                    foreach ((array) json_decode($row['facility_ids'], true) as $id) {
                        $references['reference_entries'][(int) $id] = true;
                    }
                }
                if ($table === 'reference_entries' && $row['kind'] === 'skills' && isset($row['native_id'])) {
                    $references['skills'][(int) $row['native_id']] = true;
                }
                $field = ['candidate_profiles' => 'data', 'candidate_profile_entries' => 'data', 'job_form_drafts' => 'data',
                    'job_form_details' => 'data', 'candidate_saved_searches' => 'filters', 'resume_alerts' => 'search_criteria'][$table] ?? null;
                if ($field !== null && is_array($data = json_decode($row[$field] ?? 'null', true))) {
                    collectCatalogReferences($data, $references);
                }
                collectGeographyReferences($row, $geo, $ids);
                if ($table === 'media_attachments' && $row['attachable_type'] === 'App\\Models\\City') {
                    $ids[City::class][(int) $row['attachable_id']] = true;
                }
            }
        }
        $lookups = [];
        foreach (array_intersect_key($references, array_flip(['skills', 'reference_entries'])) as $table => $keys) {
            $missing = array_keys(array_diff_key($keys, $sent[$table] ?? []));
            sort($missing);
            foreach (array_chunk($missing, 500) as $chunk) {
                foreach (deploymentDataQuery($database, $table)->whereKey($chunk)->orderBy('id')
                    ->get(['id', ...deploymentCatalogIdentities()[$table]]) as $record) {
                    $lookups[$table][] = $record->getAttributes();
                }
            }
        }
        $records = array_map(deploymentDataParentsFirst(...), $records);
        foreach ($ids as $class => $keys) {
            $model = new $class;
            $columns = $class === Country::class ? ['id', 'code'] : ['id', 'source', 'external_id'];
            $table = $model->getTable();
            $geography[$table] = [];
            foreach (array_chunk(array_keys($keys), 500) as $chunk) {
                $rows = $model->newQuery()->whereKey($chunk)->get($columns)->keyBy('id');
                foreach ($chunk as $id) {
                    $record = $rows->get($id) ?? throw new RuntimeException('A referenced location is missing');
                    $geography[$table][] = $record->getAttributes();
                }
            }
            usort($geography[$table], fn (array $left, array $right): int => $left['id'] <=> $right['id']);
        }
        $geographicTables = array_map(fn (string $class) => (new $class)->getTable(), array_values($geo));
        foreach (array_diff($tables, $operational, $geographicTables, array_keys($registry)) as $table) {
            if (! preg_match('/^[a-z][a-z0-9_]*$/D', $table) || str_starts_with($table, 'geography_city_search')
                || str_starts_with($table, 'job_listing_search')) {
                continue;
            }
            if (deploymentDataQuery($database, $table)->exists()) {
                $excluded[] = $table;
            }
        }
        sort($excluded);

        $avatars = in_array((new AvatarAsset)->getTable(), $tables, true)
            ? AvatarAsset::query()->select(['id', 'sha256'])->get()->toArray() : [];

        return ['tables' => $records, 'geography' => $geography, 'avatars' => $avatars, 'excluded' => $excluded,
            'lookups' => $lookups, 'catalog' => $catalog,
            'migrations' => in_array('migrations', $tables, true)
                ? deploymentDataQuery($database, 'migrations')->pluck('migration')->all() : []];
    });
    echo deploymentDataJson($report);
} catch (Throwable $error) {
    // Only this script's own messages are shown: database errors can carry record values.
    $reason = match (true) {
        $error->getMessage() === 'A referenced location is missing' => 'Запись ссылается на отсутствующее место.',
        str_starts_with($error->getMessage(), 'Deployment schema mismatch for ') => $error->getMessage(),
        default => 'Проверьте схему, ссылки и размер пакета.',
    };
    fwrite(STDERR, "Экспорт данных остановлен. {$reason}\n");
    exit(1);
}
