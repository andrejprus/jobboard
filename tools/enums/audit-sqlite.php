<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Casts\AsEnumArrayObject;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Pdo\Sqlite;

$root = dirname(__DIR__, 2);
$path = isset($argv[1]) ? realpath($argv[1]) : false;
if ($path === false || ! is_file($path)) {
    fwrite(STDERR, "Usage: php tools/enums/audit-sqlite.php /path/to/existing.sqlite\n");
    exit(2);
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = new Sqlite('sqlite:'.$path, options: [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]);
$db->exec('PRAGMA query_only = ON');
if ($db->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']
    || $db->query('PRAGMA foreign_key_check')->fetch() !== false) {
    fwrite(STDERR, "SQLite integrity or foreign key check failed.\n");
    exit(1);
}

function sqliteIdentifier(string $name): string
{
    return '"'.str_replace('"', '""', $name).'"';
}

$errors = [];
$checked = 0;
$projections = [
    'applications.public_status' => ['recruitment_cases', 'recruitment_stages', 'recruitment_stage_transitions'],
    // The projected offer status is computed from the persisted status and the expiry date.
    'recruitment_offers.display_status' => [],
];
foreach (glob($root.'/app/Models/*/*.php') as $file) {
    $class = 'App\\Models\\'.basename(dirname($file)).'\\'.basename($file, '.php');
    if (! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
        continue;
    }

    $model = new $class;
    $table = $model->getTable();
    foreach ($model->getCasts() as $column => $cast) {
        [$caster, $parameter] = array_pad(explode(':', $cast, 2), 2, null);
        $collection = in_array($caster, [AsEnumArrayObject::class, AsEnumCollection::class], true);
        $enum = $collection ? explode(',', $parameter ?? '')[0] : $caster;
        if (! enum_exists($enum) || ! is_subclass_of($enum, BackedEnum::class)) {
            continue;
        }

        $sources = $projections["{$table}.{$column}"] ?? [$table];
        foreach ($sources as $source) {
            $violations = auditEnumColumn($db, $source, $column, $enum, $collection);
            array_push($errors, ...$violations);
            $checked++;
        }
    }
}

/** @param class-string<BackedEnum> $enum @return list<string> */
function auditEnumColumn(Sqlite $db, string $table, string $column, string $enum, bool $collection): array
{
    $sqlColumn = sqliteIdentifier($column);
    $sqlTable = sqliteIdentifier($table);
    $columns = $db->query("PRAGMA table_info({$sqlTable})")->fetchAll(PDO::FETCH_ASSOC);
    if (! in_array($column, array_column($columns, 'name'), true)) {
        return ["{$table}.{$column}: cast column unavailable"];
    }

    if ($collection) {
        $invalidJson = $db->query("SELECT 1 FROM {$sqlTable} WHERE {$sqlColumn} IS NOT NULL AND
                CASE WHEN json_valid({$sqlColumn}) THEN json_type({$sqlColumn}) NOT IN ('array', 'object', 'null') ELSE 1 END LIMIT 1")->fetch();
        if ($invalidJson !== false) {
            return ["{$table}.{$column}: invalid enum collection JSON"];
        }
        $distinct = $db->query("SELECT DISTINCT items.value FROM {$sqlTable}
                JOIN json_each({$sqlTable}.{$sqlColumn}) AS items WHERE json_type({$sqlColumn}) <> 'null'");
    } else {
        $distinct = $db->query("SELECT DISTINCT {$sqlColumn} FROM {$sqlTable} WHERE {$sqlColumn} IS NOT NULL");
    }
    $allowed = array_column($enum::cases(), 'value');
    $invalid = 0;
    while (($row = $distinct->fetch(PDO::FETCH_NUM)) !== false) {
        if (! in_array($row[0], $allowed, true)) {
            $invalid++;
        }
    }

    return $invalid > 0 ? ["{$table}.{$column}: {$invalid} distinct values outside {$enum}"] : [];
}

$passed = $errors === [] && $checked > 0;
if (in_array('--json', $argv, true)) {
    echo json_encode(['passed' => $passed, 'checked_columns' => $checked, 'errors' => $errors], JSON_THROW_ON_ERROR).PHP_EOL;
    exit($passed ? 0 : 1);
}

if (! $passed) {
    fwrite(STDERR, implode("\n", $errors)."\n");
    exit(1);
}

echo "Enum SQLite audit passed ({$checked} cast columns)\n";
