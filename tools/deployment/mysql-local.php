<?php

declare(strict_types=1);

use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use Illuminate\Contracts\Console\Kernel;
use Pdo\Sqlite;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
require __DIR__.'/merge-release-data.php';
require __DIR__.'/mysql-transfer.php';
require __DIR__.'/mysql-review.php';

function sendReview(array $data): array
{
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    $response = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    bridgeRequire($response['complete'] === true, 'no receipt');

    return $response;
}

try {
    bridgeRequire($app->environment('local') && config('database.default') === 'sqlite'
        && config('database.connections.sqlite.database') === database_path('database.sqlite')
        && ! is_link(database_path('database.sqlite')), 'expected local source');
    config(['database.connections.sqlite.transaction_mode' => 'DEFERRED',
        'database.connections.sqlite.options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]]);
    app('db')->purge('sqlite');
    $db = app('db')->connection();
    $file = database_path('database.sqlite');
    bridgeRequire($db->getDatabaseName() === $file && realpath($file) === $file && ! glob($file.'-*')
        && app()->isDownForMaintenance(), 'local source not quiescent');
    $inode = fileinode($file);
    $sha = hash_file('sha256', $file);
    $db->transaction(static function () use ($db, $file, $sha, $inode) {
        bridgeRequire(SqliteIntegrityCheck::passes() && ! SqliteForeignKeyViolation::query()->exists(), 'invalid local database');
        $verified = 0;
        $pending = 0;
        $batch = [];
        $size = 0;
        $flush = static function (array &$batch, int &$size) use (&$verified, &$pending): void {
            if (! $batch) {
                return;
            }
            $result = sendReview(['groups' => array_values($batch)]);
            bridgeRequire($result['checked'] === array_sum(array_map(static fn ($group) => count($group['rows']), $batch)), 'incomplete receipt');
            $verified += $result['checked'];
            $pending += $result['pending'];
            $batch = [];
            $size = 0;
        };
        $append = static function ($table, $row) use (&$batch, &$size, $flush) {
            $bytes = strlen(serialize($row));
            if ($bytes + $size > 1200000 || count($batch[$table]['rows'] ?? []) >= 600) {
                $flush($batch, $size);
            }
            $batch[$table]['table'] = $table;
            $batch[$table]['rows'][] = $row;
            $size += $bytes;
        };
        $total = 0;
        foreach ($db->getSchemaBuilder()->getTableListing('main', false) as $table) {
            if (! reviewEligible($table)) {
                continue;
            }
            [$keys, $fields] = reviewColumns($db, $table);
            $query = deploymentDataQuery($db, $table)->select($fields);
            $total += $query->count();
            if (! in_array($table, bridgeCatalogs(), true)) {
                foreach ($keys as $key) {
                    $query->orderBy($key);
                }
                foreach ($query->cursor() as $record) {
                    $append($table, $record->getAttributes());
                }

                continue;
            }
            $last = null;
            $key = reviewGroupKey($table);
            do {
                $ranges = [];
                $counts = [];
                for ($i = 0; $i < 100; $i++) {
                    $page = (clone $query)->orderBy($key);
                    if ($last !== null) {
                        $page->where($key, '>', $last);
                    }
                    $rows = $page->limit($table === 'reference_entries' ? 100 : 600)
                        ->get()->map(static fn ($row) => $row->getAttributes())->all();
                    if (! $rows) {
                        break;
                    }
                    $first = $rows[0][$key];
                    $last = end($rows)[$key];
                    if ($key !== 'id') {
                        $rows = (clone $query)->whereBetween($key, [$first, $last])->get()
                            ->map(static fn ($row) => $row->getAttributes())->all();
                    }
                    $counts[$first] = count($rows);
                    $ranges[] = [$first, $last, reviewDigest($table, $rows)];
                }
                if ($ranges) {
                    $receipt = sendReview(['groups' => [['table' => $table, 'ranges' => $ranges]]]);
                    $proof = hash_init('sha256');
                    foreach ($ranges as $range) {
                        hash_update($proof, json_encode($range, JSON_THROW_ON_ERROR));
                    }
                    bridgeRequire(hash_equals(hash_final($proof), $receipt['proof']), 'range verification');
                    $bounds = array_column($ranges, 1, 0);
                    foreach ($receipt['different'] as [$lo, $hi]) {
                        bridgeRequire(isset($counts[$lo]) && $bounds[$lo] === $hi, 'range mismatch');
                        unset($counts[$lo]);
                        foreach ((clone $query)->whereBetween($key, [$lo, $hi])->orderBy('id')->cursor() as $item) {
                            $append($table, $item->getAttributes());
                        }
                    }
                    $verified += array_sum($counts);
                }
            } while ($rows);
        }
        $flush($batch, $size);
        bridgeRequire($total === $verified, 'verification count');
        clearstatcache();
        bridgeRequire(! glob($file.'-*') && $inode === fileinode($file) && hash_equals($sha, hash_file('sha256', $file)), 'source changed');
        echo json_encode(['complete' => true, 'checked' => $verified, 'pending' => $pending,
            'sha256' => $sha, 'inode' => $inode])."\n";
    });
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).' line '.$e->getLine()."\n");
    exit(1);
}
