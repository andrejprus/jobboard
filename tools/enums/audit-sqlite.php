<?php

declare(strict_types=1);

use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentStageDefinition;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Casts\AsEnumArrayObject;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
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

$connection = 'enum_storage_audit';
$app['config']->set("database.connections.{$connection}", [
    'driver' => 'sqlite',
    'database' => $path,
    'options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY],
]);
$db = DB::connection($connection);
if (! SqliteIntegrityCheck::passes($connection) || SqliteForeignKeyViolation::on($connection)->exists()) {
    fwrite(STDERR, "SQLite integrity or foreign key check failed.\n");
    exit(1);
}

$errors = [];
$checked = 0;
$projections = [
    Application::class => [
        'public_status' => [RecruitmentCase::class, RecruitmentStageDefinition::class, RecruitmentStageTransition::class],
    ],
    RecruitmentOffer::class => ['display_status' => []],
];
foreach (glob($root.'/app/Models/*/*.php') as $file) {
    $class = 'App\\Models\\'.basename(dirname($file)).'\\'.basename($file, '.php');
    if (! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
        continue;
    }

    $model = new $class;
    foreach ($model->getCasts() as $column => $cast) {
        [$caster, $parameter] = array_pad(explode(':', $cast, 2), 2, null);
        $collection = in_array($caster, [AsEnumArrayObject::class, AsEnumCollection::class], true);
        $enum = $collection ? explode(',', $parameter ?? '')[0] : $caster;
        if (! enum_exists($enum) || ! is_subclass_of($enum, BackedEnum::class)) {
            continue;
        }

        $sources = $projections[$class][$column] ?? [$class];
        foreach ($sources as $source) {
            $violations = auditEnumColumn($db, new $source, $column, $enum, $collection);
            array_push($errors, ...$violations);
            $checked++;
        }
    }
}

/**
 * @param  class-string<BackedEnum>  $enum
 * @return list<string>
 */
function auditEnumColumn(Connection $db, Model $model, string $column, string $enum, bool $collection): array
{
    $table = $model->getTable();
    if (! $db->getSchemaBuilder()->hasColumn($table, $column)) {
        return ["{$table}.{$column}: cast column unavailable"];
    }

    $allowed = array_column($enum::cases(), 'value');
    $invalid = [];
    $records = $model->setConnection($db->getName())->newQueryWithoutScopes()
        ->select($column)->whereNotNull($column)->distinct()->cursor();
    foreach ($records as $record) {
        $value = $record->getRawOriginal($column);
        if ($collection) {
            try {
                $values = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return ["{$table}.{$column}: invalid enum collection JSON"];
            }
            if ($values !== null && ! is_array($values)) {
                return ["{$table}.{$column}: invalid enum collection JSON"];
            }
        } else {
            $values = [$value];
        }
        foreach ($values ?? [] as $item) {
            if (! in_array($item, $allowed, true)) {
                $invalid[serialize($item)] = true;
            }
        }
    }

    return $invalid === [] ? [] : ["{$table}.{$column}: ".count($invalid)." distinct values outside {$enum}"];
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
