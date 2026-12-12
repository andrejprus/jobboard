<?php

declare(strict_types=1);

use App\Models\Avatars\AvatarAsset;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Pdo\Sqlite;

require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/merge-release-data.php';

$path = realpath($argv[1] ?? '');
if ($path === false || ! is_file($path)) {
    fwrite(STDERR, "Укажите файл SQLite для чтения.\n");
    exit(2);
}

$geo = ['country_id' => Country::class, 'region_id' => Region::class, 'city_id' => City::class];
$capsule = new Manager;
$capsule->addConnection(['driver' => 'sqlite', 'database' => $path, 'options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]]);
$capsule->bootEloquent();
$database = $capsule->getConnection();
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

try {
    $report = $database->transaction(function () use ($database, $registry, $operational, $geo, $userSecrets): array {
        $schema = $database->getSchemaBuilder();
        $tables = array_column($schema->getTables('main'), 'name');
        $records = $ids = $geography = $excluded = [];
        $bytes = 0;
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
            $records[$table] = [];
            foreach ($query->cursor() as $record) {
                $row = $record->getAttributes();
                $bytes += strlen(deploymentDataJson($row));
                if ($bytes > 24 * 1024 * 1024) {
                    throw new RuntimeException('Deployment data exceeds payload limit');
                }
                $records[$table][] = $row;
                collectGeographyReferences($row, $geo, $ids);
                if ($table === 'media_attachments' && $row['attachable_type'] === 'App\\Models\\City') {
                    $ids[City::class][(int) $row['attachable_id']] = true;
                }
            }
        }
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

        return ['tables' => $records, 'geography' => $geography, 'avatars' => $avatars, 'excluded' => $excluded];
    });
    echo deploymentDataJson($report);
} catch (Throwable $error) {
    // Only this script's own messages are shown: database errors can carry record values.
    $reason = match (true) {
        $error->getMessage() === 'Deployment data exceeds payload limit' => 'Записи для переноса занимают больше 24 МиБ.',
        $error->getMessage() === 'A referenced location is missing' => 'Запись ссылается на отсутствующее место.',
        str_starts_with($error->getMessage(), 'Deployment schema mismatch for ') => $error->getMessage(),
        default => 'Проверьте схему, ссылки и размер пакета.',
    };
    fwrite(STDERR, "Экспорт данных остановлен. {$reason}\n");
    exit(1);
}
