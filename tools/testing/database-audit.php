<?php

declare(strict_types=1);

use Pdo\Sqlite;

$path = $argv[1] ?? '';
$check = $argv[2] ?? '';

if (! is_file($path) || ! in_array($check, ['relationships', 'indexes', 'duplicates', 'orphaned-records'], true)) {
    fwrite(STDERR, "Укажите проверяемую фикстуру SQLite и поддерживаемую проверку.\n");
    exit(2);
}

$db = new Sqlite('sqlite:'.$path, options: [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec('PRAGMA query_only = ON');
$tables = "SELECT name FROM sqlite_schema WHERE type = 'table' AND name NOT GLOB 'sqlite_*'";

$report = match ($check) {
    'relationships' => ['relationships' => $db->query("
        SELECT tables.name AS child, fk.\"table\" AS parent, fk.id AS constraint_id,
            fk.seq AS position, fk.\"from\" AS child_column, fk.\"to\" AS parent_column,
            fk.on_update, fk.on_delete
        FROM ($tables) AS tables JOIN pragma_foreign_key_list(tables.name) AS fk
        ORDER BY tables.name, fk.id, fk.seq
    ")->fetchAll()],
    'indexes' => [
        'indexes' => $db->query("
            SELECT tables.name AS \"table\", idx.name, idx.\"unique\", idx.origin, idx.partial,
                col.seqno AS position, col.name AS column_name, col.desc AS descending, col.coll AS collation
            FROM ($tables) AS tables
            JOIN pragma_index_list(tables.name) AS idx
            JOIN pragma_index_xinfo(idx.name) AS col ON col.\"key\" = 1
            ORDER BY tables.name, idx.name, col.seqno
        ")->fetchAll(),
        'query_plan' => $db->query('EXPLAIN QUERY PLAN SELECT id FROM applications WHERE job_id = 1')->fetchAll(PDO::FETCH_COLUMN, 3),
    ],
    'orphaned-records' => ['violations' => $db->query('
        SELECT "table" AS child, parent, fkid AS constraint_id, COUNT(*) AS orphan_count
        FROM pragma_foreign_key_check
        GROUP BY "table", parent, fkid
        ORDER BY "table", parent, fkid
    ')->fetchAll()],
    'duplicates' => ['keys' => duplicateGroups($db)],
};

$passed = match ($check) {
    'duplicates' => array_sum(array_column($report['keys'], 'duplicate_groups')) === 0,
    'orphaned-records' => $report['violations'] === [],
    'relationships' => $report['relationships'] !== [],
    'indexes' => $report['indexes'] !== [] && $report['query_plan'] !== [],
};
$flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE;
echo json_encode(['passed' => $passed, ...$report], $flags | (in_array('--json', $argv, true) ? 0 : JSON_PRETTY_PRINT)).PHP_EOL;
exit($passed ? 0 : 1);

/** @return list<array{table: string, columns: list<string>, duplicate_groups: int}> */
function duplicateGroups(Sqlite $db): array
{
    $keys = [
        'applications' => ['job_id', 'user_id'],
        'company_members' => ['company_id', 'user_id'],
        'cities' => ['source', 'external_id'],
        'regions' => ['country_id', 'code'],
        'candidate_resume_grants' => ['resume_version_id', 'company_id'],
    ];

    $result = [];
    foreach ($keys as $table => $columns) {
        $group = implode(', ', $columns);
        $defined = implode(' IS NOT NULL AND ', $columns).' IS NOT NULL';
        $groups = $db->query("SELECT COUNT(*) FROM (SELECT 1 FROM $table WHERE $defined GROUP BY $group HAVING COUNT(*) > 1)")
            ->fetchColumn();
        $result[] = ['table' => $table, 'columns' => $columns, 'duplicate_groups' => (int) $groups];
    }

    return $result;
}
