<?php

declare(strict_types=1);

use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Geography\City;
use App\Models\Geography\Region;
use App\Models\Resumes\ResumeGrant;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIndex;
use App\Models\SystemHealth\SqliteIndexColumn;
use App\Models\SystemHealth\SqliteSchemaEntry;
use App\Support\SystemHealth\SqliteQueryPlan;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;
use Pdo\Sqlite;

$arguments = $_SERVER['argv'] ?? [];
$path = $arguments[1] ?? '';
$check = $arguments[2] ?? '';

if (! is_file($path) || ! in_array($check, ['relationships', 'indexes', 'duplicates', 'orphaned-records'], true)) {
    fwrite(STDERR, "Укажите проверяемую фикстуру SQLite и поддерживаемую проверку.\n");
    exit(2);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$capsule = new Manager;
$capsule->addConnection(['driver' => 'sqlite', 'database' => $path, 'options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]]);
$capsule->bootEloquent();
$database = $capsule->getConnection();

$report = match ($check) {
    'relationships' => ['relationships' => databaseRelationships($database)],
    'indexes' => databaseIndexes(),
    'orphaned-records' => ['violations' => orphanedRecords()],
    'duplicates' => ['keys' => duplicateGroups()],
};

$passed = match ($check) {
    'duplicates' => array_sum(array_column($report['keys'], 'duplicate_groups')) === 0,
    'orphaned-records' => $report['violations'] === [],
    'relationships' => $report['relationships'] !== [],
    'indexes' => $report['indexes'] !== [] && $report['query_plan']['indexes'] !== [] && ! $report['query_plan']['temporary_sort'],
};
$flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE;
echo json_encode(['passed' => $passed, ...$report], $flags | (in_array('--json', $arguments, true) ? 0 : JSON_PRETTY_PRINT)).PHP_EOL;
exit($passed ? 0 : 1);

function databaseRelationships(Connection $database): array
{
    $schema = $database->getSchemaBuilder();
    $tables = array_column($schema->getTables('main'), 'name');
    sort($tables);
    $relationships = [];
    foreach ($tables as $table) {
        foreach ($schema->getForeignKeys($table) as $constraint => $foreignKey) {
            foreach ($foreignKey['columns'] as $position => $column) {
                $relationships[] = [
                    'child' => $table, 'parent' => $foreignKey['foreign_table'], 'constraint_id' => $constraint,
                    'position' => $position, 'child_column' => $column, 'parent_column' => $foreignKey['foreign_columns'][$position],
                    'on_update' => strtoupper($foreignKey['on_update']), 'on_delete' => strtoupper($foreignKey['on_delete']),
                ];
            }
        }
    }

    return $relationships;
}

function databaseIndexes(): array
{
    $tables = SqliteSchemaEntry::query()->where('type', 'table')->pluck('name')
        ->reject(fn (string $name): bool => str_starts_with($name, 'sqlite_'))->all();
    $entries = SqliteIndex::query()->whereIn('arg', $tables)->orderBy('arg')->orderBy('name')
        ->get(['arg', 'name', 'unique', 'origin', 'partial']);
    $columns = SqliteIndexColumn::query()->whereIn('arg', $entries->pluck('name')->all())->where('key', 1)
        ->orderBy('seqno')->get(['arg', 'name', 'seqno', 'desc', 'coll'])->groupBy('arg');
    $indexes = [];
    foreach ($entries as $entry) {
        $name = $entry->getAttribute('name');
        foreach ($columns->get($name, []) as $column) {
            $indexes[] = [
                'table' => $entry->getAttribute('arg'), 'name' => $name, 'unique' => $entry->getAttribute('unique'),
                'origin' => $entry->getAttribute('origin'), 'partial' => $entry->getAttribute('partial'),
                'position' => $column->getAttribute('seqno'), 'column_name' => $column->getAttribute('name'),
                'descending' => $column->getAttribute('desc'), 'collation' => $column->getAttribute('coll'),
            ];
        }
    }

    return ['indexes' => $indexes, 'query_plan' => SqliteQueryPlan::inspect(Application::query()->where('job_id', 1)->select('id'))];
}

function orphanedRecords(): array
{
    $groups = [];
    foreach (SqliteForeignKeyViolation::query()->cursor() as $row) {
        $child = $row->getAttribute('table');
        $parent = $row->getAttribute('parent');
        $constraint = $row->getAttribute('fkid');
        $key = serialize([$child, $parent, $constraint]);
        $groups[$key] ??= ['child' => $child, 'parent' => $parent, 'constraint_id' => $constraint, 'orphan_count' => 0];
        $groups[$key]['orphan_count']++;
    }
    $result = array_values($groups);
    usort($result, fn (array $left, array $right): int => [$left['child'], $left['parent'], $left['constraint_id']]
        <=> [$right['child'], $right['parent'], $right['constraint_id']]);

    return $result;
}

/** @return list<array{table: string, columns: list<string>, duplicate_groups: int}> */
function duplicateGroups(): array
{
    $keys = [
        Application::class => ['job_id', 'user_id'],
        CompanyMember::class => ['company_id', 'user_id'],
        City::class => ['source', 'external_id'],
        Region::class => ['country_id', 'code'],
        ResumeGrant::class => ['resume_version_id', 'company_id'],
    ];

    $result = [];
    foreach ($keys as $model => $columns) {
        $query = $model::query()->withoutGlobalScopes()->select($columns)->whereNotNull($columns);
        foreach ($columns as $column) {
            $query->orderBy($column);
        }
        $previous = null;
        $duplicate = false;
        $groups = 0;
        foreach ($query->cursor() as $row) {
            $values = $row->getAttributes();
            if ($values !== $previous) {
                $previous = $values;
                $duplicate = false;
            } elseif (! $duplicate) {
                $duplicate = true;
                $groups++;
            }
        }
        $result[] = ['table' => $query->getModel()->getTable(), 'columns' => $columns, 'duplicate_groups' => $groups];
    }

    return $result;
}
